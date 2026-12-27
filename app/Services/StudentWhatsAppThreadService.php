<?php

namespace App\Services;

use App\Enums\MetaWhatsAppMessageDirection;
use App\Enums\MetaWhatsAppMessageStatus;
use App\Enums\WhatsAppRecipientStatus;
use App\Models\MetaWhatsAppMessage;
use App\Models\MetaWhatsAppTemplate;
use App\Models\Student;
use App\Models\WhatsAppCampaignRecipient;
use App\Support\CombinedHomeworkWhatsAppTemplate;
use App\Support\MetaWhatsAppInboundMessageParser;
use App\Support\StudentWhatsAppThreadItem;
use App\Support\WhatsAppInboxBodyPreview;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class StudentWhatsAppThreadService
{
    protected ?Collection $threadTemplatesByName = null;

    /** @var array<int, WhatsAppCampaignRecipient|null>|null */
    protected ?array $threadRecipientsById = null;

    public function __construct(
        protected MetaWhatsAppService $meta,
        protected WhatsAppTemplateParamResolver $paramResolver,
        protected MetaWhatsAppMediaService $media,
    ) {}

    /**
     * @return Collection<int, StudentWhatsAppThreadItem>
     */
    public function threadForStudent(Student $student, int $limit = 50, bool $downloadPendingMedia = true): Collection
    {
        $this->rememberThreadTemplates();
        $phone = $this->normalizePhone((string) $student->mobile);
        $metaSupported = $this->metaMessagesSupported();

        $campaignMessages = WhatsAppCampaignRecipient::query()
            ->where(function ($query) use ($student, $phone): void {
                $query->whereIn('student_id', $this->studentIdsSharingMobile($student));

                foreach ($this->phoneKeys($phone) as $key) {
                    $query->orWhere('phone', $key);
                }
            })
            ->with(['campaign.template'])
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get()
            ->filter(function (WhatsAppCampaignRecipient $row) use ($metaSupported): bool {
                if (! $metaSupported) {
                    return true;
                }

                return $row->status !== WhatsAppRecipientStatus::Sent;
            })
            ->map(fn (WhatsAppCampaignRecipient $row): StudentWhatsAppThreadItem => new StudentWhatsAppThreadItem(
                key: 'campaign-'.$row->id,
                source: 'campaign',
                direction: 'outbound',
                body: $this->campaignDisplayBody($row),
                status: (string) ($row->status?->value ?? 'pending'),
                statusLabel: $row->status?->label() ?? 'Pending',
                at: $row->created_at,
                templateName: null,
                provider: 'meta',
                errorMessage: $row->status?->value === 'failed' ? (string) ($row->error_message ?? '') : null,
            ));

        $metaMessages = $metaSupported
            ? $this->loadMetaMessages($student, $phone, $limit, $downloadPendingMedia)
            : collect();

        return $campaignMessages
            ->concat($metaMessages)
            ->filter(fn (StudentWhatsAppThreadItem $item): bool => $item->at !== null)
            ->sortBy(fn (StudentWhatsAppThreadItem $item) => $item->at?->timestamp ?? 0)
            ->values()
            ->take($limit);
    }

    public function sessionOpenForStudent(Student $student): bool
    {
        $phone = $this->normalizePhone((string) $student->mobile);

        if ($phone === '') {
            return false;
        }

        return $this->sessionOpenForPhone($phone, $student->id);
    }

    public function sessionOpenForPhone(string $phone, ?int $studentId = null): bool
    {
        if (! $this->metaMessagesSupported() || ! $this->meta->isConfigured()) {
            return false;
        }

        $phone = $this->normalizePhone($phone);

        if ($phone === '') {
            return false;
        }

        $lastInbound = MetaWhatsAppMessage::query()
            ->where('direction', MetaWhatsAppMessageDirection::Inbound->value)
            ->where(function ($query) use ($studentId, $phone): void {
                $query->where('phone', $phone);

                if ($studentId) {
                    $query->orWhere('student_id', $studentId);
                }
            })
            ->latest('created_at')
            ->first();

        return $lastInbound?->created_at?->gt(now()->subHours(24)) ?? false;
    }

    /**
     * Same 24-hour rule as sessionOpenForPhone(), for many chats in one query.
     *
     * @param  list<string>  $phones
     * @param  list<int>  $studentIds
     * @return array{phones: array<string, true>, students: array<int, true>}
     */
    public function openSessionLookup(array $phones, array $studentIds): array
    {
        $empty = ['phones' => [], 'students' => []];

        if (! $this->metaMessagesSupported() || ! $this->meta->isConfigured()) {
            return $empty;
        }

        $phones = array_values(array_unique(array_filter($phones, fn (string $phone): bool => $phone !== '')));
        $studentIds = array_values(array_unique(array_filter($studentIds)));

        if ($phones === [] && $studentIds === []) {
            return $empty;
        }

        $rows = MetaWhatsAppMessage::query()
            ->where('direction', MetaWhatsAppMessageDirection::Inbound->value)
            ->where('created_at', '>=', now()->subHours(24))
            ->where(function ($query) use ($phones, $studentIds): void {
                if ($phones !== []) {
                    $query->whereIn('phone', $phones);
                }

                if ($studentIds !== []) {
                    if ($phones === []) {
                        $query->whereIn('student_id', $studentIds);
                    } else {
                        $query->orWhereIn('student_id', $studentIds);
                    }
                }
            })
            ->get(['phone', 'student_id']);

        $openPhones = [];
        $openStudents = [];

        foreach ($rows as $row) {
            $phone = $this->normalizePhone((string) $row->phone);

            if ($phone !== '') {
                $openPhones[$phone] = true;
            }

            if ($row->student_id) {
                $openStudents[(int) $row->student_id] = true;
            }
        }

        return ['phones' => $openPhones, 'students' => $openStudents];
    }

    public function downloadNextPendingMedia(?Student $student, ?string $phone = null): void
    {
        if (! $this->metaMessagesSupported()) {
            return;
        }

        $phone = $this->normalizePhone((string) ($phone ?: $student?->mobile ?: ''));

        if ($student) {
            $query = MetaWhatsAppMessage::query()->orderByDesc('created_at')->limit(50);

            if ($phone !== '') {
                $query->where(function ($inner) use ($student, $phone): void {
                    $inner->where('student_id', $student->id)
                        ->orWhere('phone', $phone);
                });
            } else {
                $query->where('student_id', $student->id);
            }

            $rows = $query->get();
        } elseif ($phone !== '') {
            $rows = MetaWhatsAppMessage::query()
                ->where('phone', $phone)
                ->orderByDesc('created_at')
                ->limit(50)
                ->get();
        } else {
            return;
        }

        $this->media->syncPendingDownloads($rows, 1, 6, true);
    }

    /**
     * @return Collection<int, StudentWhatsAppThreadItem>
     */
    public function threadForPhone(string $phone, int $limit = 50, bool $downloadPendingMedia = true): Collection
    {
        $this->rememberThreadTemplates();
        $phone = $this->normalizePhone($phone);

        if ($phone === '' || ! $this->metaMessagesSupported()) {
            return collect();
        }

        return $this->loadMetaMessagesByPhone($phone, $limit, $downloadPendingMedia)
            ->filter(fn (StudentWhatsAppThreadItem $item): bool => $item->at !== null)
            ->sortBy(fn (StudentWhatsAppThreadItem $item) => $item->at?->timestamp ?? 0)
            ->values()
            ->take($limit);
    }

    protected function metaMessagesSupported(): bool
    {
        return Schema::hasTable('meta_whatsapp_messages');
    }

    /**
     * @return Collection<int, StudentWhatsAppThreadItem>
     */
    protected function loadMetaMessages(Student $student, string $phone, int $limit, bool $downloadPendingMedia = true): Collection
    {
        $metaQuery = MetaWhatsAppMessage::query()
            ->with('sentBy:id,name')
            ->orderByDesc('created_at')
            ->limit($limit);

        if ($phone !== '') {
            $metaQuery->where(function ($query) use ($student, $phone): void {
                $query->where('student_id', $student->id)
                    ->orWhere('phone', $phone);
            });
        } else {
            $metaQuery->where('student_id', $student->id);
        }

        return $this->mapMetaMessageRows($metaQuery->get(), $downloadPendingMedia);
    }

    /**
     * @return Collection<int, StudentWhatsAppThreadItem>
     */
    protected function loadMetaMessagesByPhone(string $phone, int $limit, bool $downloadPendingMedia = true): Collection
    {
        $rows = MetaWhatsAppMessage::query()
            ->with('sentBy:id,name')
            ->where('phone', $phone)
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get();

        return $this->mapMetaMessageRows($rows, $downloadPendingMedia);
    }

    /**
     * @param  Collection<int, MetaWhatsAppMessage>  $rows
     * @return Collection<int, StudentWhatsAppThreadItem>
     */
    protected function mapMetaMessageRows(Collection $rows, bool $downloadPendingMedia = true): Collection
    {
        $this->rememberThreadTemplates();
        $this->rememberThreadRecipients($rows);

        if ($downloadPendingMedia && $rows->isNotEmpty()) {
            $this->media->syncPendingDownloads($rows);
            $rows = MetaWhatsAppMessage::query()
                ->with('sentBy:id,name')
                ->whereIn('id', $rows->pluck('id'))
                ->orderByDesc('created_at')
                ->get();
        }

        return $rows
            ->map(function (MetaWhatsAppMessage $row): ?StudentWhatsAppThreadItem {
                try {
                    if (Schema::hasColumn('meta_whatsapp_messages', 'message_type')) {
                        $row = $this->media->prepareForThreadDisplay($row);
                    }

                    $status = MetaWhatsAppMessageStatus::tryFrom($row->status);
                    $messageType = Schema::hasColumn('meta_whatsapp_messages', 'message_type')
                        ? (string) ($row->message_type ?: 'text')
                        : 'text';
                    $caption = Schema::hasColumn('meta_whatsapp_messages', 'caption')
                        ? trim((string) ($row->caption ?? ''))
                        : '';
                    $body = $this->metaDisplayBody($row);
                    $mediaUrl = $this->media->mediaUrl($row);
                    $locationUrl = $messageType === 'location' ? $this->locationUrlFromPayload($row) : null;
                    $mediaPending = MetaWhatsAppInboundMessageParser::isMediaType($messageType)
                        && $mediaUrl === null
                        && filled($row->media_id ?? $this->mediaIdFromRowPayload($row));

                    $senderLabel = null;
                    if (Schema::hasColumn('meta_whatsapp_messages', 'send_actor')) {
                        $senderLabel = $row->senderLabel();
                    }

                    $replyTo = null;
                    $rawReplyTo = data_get($row->payload, 'crm_reply_to');
                    if (is_array($rawReplyTo) && filled($rawReplyTo['body'] ?? null)) {
                        $replyTo = [
                            'wamid' => (string) ($rawReplyTo['wamid'] ?? ''),
                            'sender' => (string) ($rawReplyTo['sender'] ?? 'Message'),
                            'body' => (string) ($rawReplyTo['body'] ?? ''),
                        ];
                    }

                    return new StudentWhatsAppThreadItem(
                        key: 'meta-'.$row->id,
                        source: 'meta',
                        direction: $row->direction,
                        body: $body,
                        status: $row->status,
                        statusLabel: $status?->label() ?? ucfirst($row->status),
                        at: $row->created_at,
                        templateName: null,
                        provider: 'meta',
                        messageType: $messageType,
                        mediaUrl: $mediaUrl,
                        mediaMimeType: $row->media_mime_type,
                        mediaFilename: $row->media_filename,
                        caption: $caption !== '' ? $caption : null,
                        locationUrl: $locationUrl,
                        mediaPending: $mediaPending,
                        metaMessageId: $row->id,
                        senderLabel: $senderLabel,
                        wamid: filled($row->wamid) ? (string) $row->wamid : null,
                        replyTo: $replyTo,
                    );
                } catch (\Throwable $exception) {
                    report($exception);

                    return null;
                }
            })
            ->filter()
            ->values();
    }

    protected function campaignDisplayBody(WhatsAppCampaignRecipient $row): string
    {
        $templateName = (string) ($row->campaign?->template?->name ?? '');
        $messageSent = trim((string) ($row->message_sent ?? ''));

        if ($messageSent !== '' && ! $this->isTemplateSlug($messageSent, $templateName)) {
            return $messageSent;
        }

        $templateBody = trim((string) ($row->campaign?->template?->body ?? ''));

        if ($templateBody !== '') {
            $params = is_array($row->template_params) ? array_values($row->template_params) : [];
            $bodyVariables = data_get($row->campaign?->template?->provider_meta, 'body_variables', []);
            $bodyVariables = is_array($bodyVariables) ? array_values($bodyVariables) : [];
            $preview = $this->paramResolver->buildPreview($templateBody, $params, $bodyVariables);

            if (filled($preview)) {
                return $preview;
            }

            return $templateBody;
        }

        $metaBody = $this->metaTemplateBody($templateName);

        if ($metaBody !== null) {
            return $metaBody;
        }

        return $messageSent !== '' ? $messageSent : ($templateName !== '' ? $templateName : 'WhatsApp message');
    }

    protected function metaDisplayBody(MetaWhatsAppMessage $row): string
    {
        $messageType = Schema::hasColumn('meta_whatsapp_messages', 'message_type')
            ? (string) ($row->message_type ?? 'text')
            : 'text';
        $caption = Schema::hasColumn('meta_whatsapp_messages', 'caption')
            ? trim((string) ($row->caption ?? ''))
            : '';
        $preview = trim((string) ($row->body_preview ?? ''));
        $templateName = (string) ($row->template_name ?? '');

        if (MetaWhatsAppInboundMessageParser::isMediaType($messageType) || in_array($messageType, ['sticker', 'location', 'reaction'], true)) {
            return MetaWhatsAppInboundMessageParser::previewLabel($messageType, $preview, $caption);
        }

        if ($preview !== '' && ! $this->isTemplateSlug($preview, $templateName)) {
            if (! str_contains($preview, '{{')) {
                $rebuilt = $this->rebuildOutboundPreview($row);
                if (is_string($rebuilt) && $rebuilt !== '' && mb_strlen($rebuilt) > mb_strlen($preview) && ! str_contains($rebuilt, '{{')) {
                    return $rebuilt;
                }

                return $this->finishTruncatedTemplatePreview($preview, $row);
            }

            $rebuilt = $this->rebuildOutboundPreview($row);
            if ($rebuilt !== null && $rebuilt !== '') {
                return $rebuilt;
            }

            return $preview;
        }

        if ($templateName !== '') {
            $metaTemplate = $this->metaTemplate($templateName, (string) ($row->language ?? ''));

            if ($metaTemplate && filled($metaTemplate->body)) {
                $rebuilt = $this->rebuildOutboundPreview($row);
                if ($rebuilt !== null && $rebuilt !== '') {
                    return $rebuilt;
                }

                return (string) $metaTemplate->body;
            }
        }

        return $preview !== '' ? $preview : 'Message';
    }

    protected function finishTruncatedTemplatePreview(string $preview, MetaWhatsAppMessage $row): string
    {
        $templateName = (string) ($row->template_name ?? '');
        $templateBody = '';

        if ($templateName !== '') {
            $metaTemplate = $this->metaTemplate($templateName, (string) ($row->language ?? ''));
            if ($metaTemplate && filled($metaTemplate->body)) {
                $templateBody = (string) $metaTemplate->body;
            }
        }

        if ($templateBody === '' && CombinedHomeworkWhatsAppTemplate::looksLikeName($templateName)) {
            $templateBody = CombinedHomeworkWhatsAppTemplate::BODY;
        }

        if ($templateBody === '') {
            return $preview;
        }

        return WhatsAppInboxBodyPreview::appendMissingTemplateSuffix($preview, $templateBody);
    }

    protected function rebuildOutboundPreview(MetaWhatsAppMessage $row): ?string
    {
        $recipientId = $row->whatsapp_campaign_recipient_id;

        if (! filled($recipientId)) {
            return null;
        }

        $recipientId = (int) $recipientId;
        $recipient = $this->threadRecipientsById !== null
            ? ($this->threadRecipientsById[$recipientId] ?? null)
            : WhatsAppCampaignRecipient::query()->find($recipientId);

        if (! $recipient) {
            return null;
        }

        $messageSent = trim((string) ($recipient->message_sent ?? ''));
        if ($messageSent !== '' && ! str_contains($messageSent, '{{')) {
            return $messageSent;
        }

        $params = is_array($recipient->template_params) ? array_values($recipient->template_params) : [];
        if ($params === []) {
            return null;
        }

        $templateName = (string) ($row->template_name ?? '');
        if ($templateName === '') {
            return null;
        }

        $metaTemplate = $this->metaTemplate($templateName, (string) ($row->language ?? ''));
        if (! $metaTemplate || blank($metaTemplate->body)) {
            return null;
        }

        $bodyVariables = data_get($metaTemplate->provider_meta, 'body_variables', []);
        $bodyVariables = is_array($bodyVariables) ? array_values($bodyVariables) : [];

        return $this->paramResolver->buildPreview(
            (string) $metaTemplate->body,
            $params,
            $bodyVariables,
        );
    }

    protected function mediaIdFromRowPayload(MetaWhatsAppMessage $row): ?string
    {
        if (filled($row->media_id)) {
            return (string) $row->media_id;
        }

        $payload = is_array($row->payload) ? $row->payload : [];
        $type = (string) ($row->message_type ?? $payload['type'] ?? '');

        if ($type === '') {
            return null;
        }

        $mediaId = (string) data_get($payload, "{$type}.id", '');

        return $mediaId !== '' ? $mediaId : null;
    }

    protected function locationUrlFromPayload(MetaWhatsAppMessage $row): ?string
    {
        $payload = is_array($row->payload) ? $row->payload : [];
        $latitude = data_get($payload, 'location.latitude');
        $longitude = data_get($payload, 'location.longitude');

        if (! is_numeric($latitude) || ! is_numeric($longitude)) {
            return null;
        }

        return 'https://www.google.com/maps?q='.rawurlencode($latitude.','.$longitude);
    }

    protected function metaTemplateBody(string $templateName): ?string
    {
        if ($templateName === '') {
            return null;
        }

        $metaTemplate = $this->metaTemplate($templateName, '');

        return filled($metaTemplate?->body) ? (string) $metaTemplate->body : null;
    }

    protected function rememberThreadTemplates(): void
    {
        if ($this->threadTemplatesByName !== null) {
            return;
        }

        $this->threadTemplatesByName = MetaWhatsAppTemplate::query()
            ->where('is_active', true)
            ->orderByDesc('synced_at')
            ->get()
            ->groupBy('name');
    }

    /**
     * @param  Collection<int, MetaWhatsAppMessage>  $rows
     */
    protected function rememberThreadRecipients(Collection $rows): void
    {
        $ids = $rows
            ->pluck('whatsapp_campaign_recipient_id')
            ->filter()
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values();

        $this->threadRecipientsById = [];

        if ($ids->isEmpty()) {
            return;
        }

        $found = WhatsAppCampaignRecipient::query()
            ->whereIn('id', $ids->all())
            ->get()
            ->keyBy(fn (WhatsAppCampaignRecipient $recipient): int => (int) $recipient->id);

        foreach ($ids as $id) {
            $this->threadRecipientsById[$id] = $found->get($id);
        }
    }

    protected function metaTemplate(string $name, string $language): ?MetaWhatsAppTemplate
    {
        if ($this->threadTemplatesByName !== null) {
            $matches = $this->threadTemplatesByName->get($name, collect());

            if ($language !== '') {
                $match = $matches->first(
                    fn (MetaWhatsAppTemplate $template): bool => (string) $template->language === $language
                );

                if ($match) {
                    return $match;
                }
            }

            return $matches->first();
        }

        $query = MetaWhatsAppTemplate::query()
            ->where('name', $name)
            ->where('is_active', true);

        if ($language !== '') {
            $match = (clone $query)->where('language', $language)->first();

            if ($match) {
                return $match;
            }
        }

        return $query->orderByDesc('synced_at')->first();
    }

    protected function isTemplateSlug(string $text, string $templateName): bool
    {
        if ($templateName === '') {
            return false;
        }

        return strcasecmp(trim($text), trim($templateName)) === 0;
    }

    public function findStudentByPhone(string $phone): ?Student
    {
        $normalized = $this->normalizePhone($phone);

        if ($normalized === '') {
            return null;
        }

        $candidates = [$normalized];

        if (strlen($normalized) === 12 && str_starts_with($normalized, '91')) {
            $candidates[] = substr($normalized, 2);
        }

        return Student::query()
            ->where(function ($query) use ($candidates): void {
                foreach ($candidates as $candidate) {
                    $query->orWhere('mobile', 'like', '%'.$candidate);
                }
            })
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Every student who uses this same parent mobile. The WhatsApp chat belongs to the number.
     *
     * @return list<int>
     */
    public function studentIdsSharingMobile(Student $student): array
    {
        $digits = preg_replace('/\D+/', '', (string) $student->mobile) ?? '';

        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            $digits = substr($digits, 2);
        }

        if (! preg_match('/^[6-9]\d{9}$/', $digits)) {
            return [(int) $student->id];
        }

        $ids = Student::query()
            ->where('mobile', $digits)
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();

        $ids[] = (int) $student->id;

        return array_values(array_unique($ids));
    }

    /**
     * @return list<string>
     */
    protected function phoneKeys(string $normalizedPhone): array
    {
        if ($normalizedPhone === '') {
            return [];
        }

        $keys = [$normalizedPhone];

        if (strlen($normalizedPhone) === 12 && str_starts_with($normalizedPhone, '91')) {
            $keys[] = substr($normalizedPhone, 2);
        }

        return $keys;
    }

    public function normalizePhoneForStorage(string $phone): string
    {
        return $this->normalizePhone($phone);
    }

    protected function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        if (strlen($digits) === 10) {
            return '91'.$digits;
        }

        return $digits;
    }
}
