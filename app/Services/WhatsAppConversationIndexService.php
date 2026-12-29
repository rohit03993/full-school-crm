<?php

namespace App\Services;

use App\Enums\MetaWhatsAppMessageDirection;
use App\Enums\MetaWhatsAppMessageStatus;
use App\Enums\StudentStatus;
use App\Enums\VisitStatus;
use App\Enums\WhatsAppContactKind;
use App\Models\Enquiry;
use App\Models\MetaWhatsAppMessage;
use App\Models\Student;
use App\Models\WhatsAppCampaignRecipient;
use App\Models\WhatsAppConversation;
use App\Support\MetaWhatsAppInboundMessageParser;
use App\Support\WhatsAppInboxContact;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class WhatsAppConversationIndexService
{
    public function __construct(
        protected StudentWhatsAppThreadService $thread,
        protected WhatsAppInboxContactResolver $contacts,
        protected WhatsAppInboxViewService $views,
    ) {}

    public function refreshPhone(?string $rawPhone): void
    {
        if (! Schema::hasTable('whatsapp_conversations')) {
            return;
        }

        try {
            $phone = $this->thread->normalizePhoneForStorage((string) $rawPhone);

            if ($phone === '') {
                return;
            }

            $variants = array_values(array_unique(array_filter([
                $phone,
                strlen($phone) === 12 && str_starts_with($phone, '91') ? substr($phone, 2) : null,
                strlen($phone) === 10 ? '91'.$phone : null,
            ])));

            $latestMeta = Schema::hasTable('meta_whatsapp_messages')
                ? MetaWhatsAppMessage::query()
                    ->with('student:id,name,mobile,status')
                    ->whereIn('phone', $variants)
                    ->orderByDesc('id')
                    ->first()
                : null;

            if ($latestMeta === null) {
                $this->refreshFromCampaignOrDelete($phone, $variants);

                return;
            }

            $contact = $this->contacts->resolve($phone);
            $student = $contact->student ?? $latestMeta->student;
            $studentId = $student?->id;

            $lastOutboundStatus = MetaWhatsAppMessage::query()
                ->whereIn('phone', $variants)
                ->where('direction', MetaWhatsAppMessageDirection::Outbound->value)
                ->orderByDesc('id')
                ->value('status');

            $lastSendFailed = $lastOutboundStatus === MetaWhatsAppMessageStatus::Failed->value;

            $inboundCutoff = now()->subHours(24);
            $latestInboundAt = MetaWhatsAppMessage::query()
                ->whereIn('phone', $variants)
                ->where('direction', MetaWhatsAppMessageDirection::Inbound->value)
                ->orderByDesc('created_at')
                ->value('created_at');

            $sessionExpiresAt = $latestInboundAt
                ? Carbon::parse($latestInboundAt)->addHours(24)
                : null;

            if ($sessionExpiresAt !== null && $sessionExpiresAt->isPast()) {
                $sessionExpiresAt = null;
            }

            $direction = $latestMeta->direction === MetaWhatsAppMessageDirection::Inbound->value
                ? 'inbound'
                : 'outbound';

            $preview = trim((string) ($latestMeta->body_preview ?? ''));
            if ($preview === '' && $latestMeta->message_type === 'template') {
                $preview = 'Template: '.($latestMeta->template_name ?: 'WhatsApp notice');
            } elseif ($preview === '') {
                $preview = MetaWhatsAppInboundMessageParser::summary($latestMeta);
            }

            $seenByMap = $this->views->seenByPhone([$phone => (int) $latestMeta->id]);
            $seenBy = $seenByMap[$phone] ?? [];

            $leadStatus = null;
            if ($contact->kind === WhatsAppContactKind::Lead && $studentId !== null) {
                $rawStatus = Enquiry::query()
                    ->where('student_id', $studentId)
                    ->orderByDesc('id')
                    ->value('latest_visit_status');
                $leadStatus = $rawStatus instanceof VisitStatus
                    ? $rawStatus->value
                    : (filled($rawStatus) ? (string) $rawStatus : null);
            }

            $contactName = $contact->displayName;
            if (($contactName === 'Unknown contact' || $contactName === '') && $student?->name) {
                $contactName = $student->name;
            }

            WhatsAppConversation::query()->updateOrCreate(
                ['phone' => $phone],
                [
                    'student_id' => $studentId,
                    'staff_user_id' => $contact->staff?->id,
                    'contact_name' => mb_substr($contactName, 0, 191),
                    'phone_display' => $this->displayPhone($phone),
                    'contact_kind' => $contact->kind->value,
                    'contact_tags' => $contact->tagLabels(),
                    'lead_status' => $leadStatus,
                    'is_linked' => $contact->isLinked() || $student !== null,
                    'last_message_id' => (int) $latestMeta->id,
                    'last_direction' => $direction,
                    'last_preview' => mb_substr($preview, 0, 490),
                    'last_at' => $latestMeta->created_at ?? now(),
                    'needs_reply' => $direction === 'inbound' && $seenBy === [],
                    'last_send_failed' => $lastSendFailed,
                    'session_expires_at' => $sessionExpiresAt,
                    'seen_by' => $seenBy,
                ],
            );
        } catch (\Throwable $exception) {
            report($exception);
        }
    }

    public function refreshLeadStatusForStudent(?int $studentId): void
    {
        if (! $studentId || ! Schema::hasTable('whatsapp_conversations')) {
            return;
        }

        try {
            $rawStatus = Enquiry::query()
                ->where('student_id', $studentId)
                ->orderByDesc('id')
                ->value('latest_visit_status');

            $leadStatus = $rawStatus instanceof VisitStatus
                ? $rawStatus->value
                : (filled($rawStatus) ? (string) $rawStatus : null);

            WhatsAppConversation::query()
                ->where('student_id', $studentId)
                ->update(['lead_status' => $leadStatus]);
        } catch (\Throwable $exception) {
            report($exception);
        }
    }

    public function syncAllChunked(int $chunkSize = 400): int
    {
        if (! Schema::hasTable('whatsapp_conversations')) {
            return 0;
        }

        $totalSynced = 0;
        $convService = app(MetaWhatsAppConversationService::class);

        // Process in large batches via existing service logic once, then upsert in chunks.
        $conversations = $convService->recentConversations(null, 20000);

        $leadStudentIds = $conversations
            ->filter(fn ($c): bool => $c->contactKind === WhatsAppContactKind::Lead->value && $c->studentId !== null)
            ->pluck('studentId')
            ->unique()
            ->values();

        $leadStatusMap = $leadStudentIds->isNotEmpty()
            ? Enquiry::query()
                ->whereIn('student_id', $leadStudentIds)
                ->orderByDesc('id')
                ->get(['student_id', 'latest_visit_status'])
                ->unique('student_id')
                ->mapWithKeys(function (Enquiry $enquiry): array {
                    $status = $enquiry->latest_visit_status instanceof VisitStatus
                        ? $enquiry->latest_visit_status
                        : VisitStatus::tryFrom((string) $enquiry->latest_visit_status);

                    return [$enquiry->student_id => $status?->value];
                })
            : collect();

        $now = now()->toDateTimeString();

        foreach ($conversations->chunk($chunkSize) as $chunk) {
            $rows = [];
            foreach ($chunk as $c) {
                $phone = trim((string) $c->phone);
                if ($phone === '') {
                    continue;
                }

                $rows[] = [
                    'phone' => $phone,
                    'student_id' => $c->studentId,
                    'staff_user_id' => $c->staffUserId,
                    'contact_name' => mb_substr((string) $c->studentName, 0, 191),
                    'phone_display' => (string) $c->phoneDisplay,
                    'contact_kind' => (string) $c->contactKind,
                    'contact_tags' => json_encode($c->contactTags),
                    'lead_status' => $c->studentId ? ($leadStatusMap->get($c->studentId) ?? null) : null,
                    'is_linked' => $c->isLinked ? 1 : 0,
                    'last_message_id' => $c->lastMessageId,
                    'last_direction' => (string) $c->lastDirection,
                    'last_preview' => mb_substr((string) $c->preview, 0, 490),
                    'last_at' => $c->lastAt?->toDateTimeString(),
                    'needs_reply' => $c->needsReply ? 1 : 0,
                    'last_send_failed' => $c->lastSendFailed ? 1 : 0,
                    'session_expires_at' => $c->sessionOpen ? now()->addHours(24)->toDateTimeString() : null,
                    'seen_by' => json_encode($c->seenBy),
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if ($rows !== []) {
                DB::table('whatsapp_conversations')->upsert(
                    $rows,
                    ['phone'],
                    [
                        'student_id',
                        'staff_user_id',
                        'contact_name',
                        'phone_display',
                        'contact_kind',
                        'contact_tags',
                        'lead_status',
                        'is_linked',
                        'last_message_id',
                        'last_direction',
                        'last_preview',
                        'last_at',
                        'needs_reply',
                        'last_send_failed',
                        'session_expires_at',
                        'seen_by',
                        'updated_at',
                    ],
                );
                $totalSynced += count($rows);
            }
        }

        return $totalSynced;
    }

    /**
     * @param  list<string>  $variants
     */
    protected function refreshFromCampaignOrDelete(string $phone, array $variants): void
    {
        $recipient = WhatsAppCampaignRecipient::query()
            ->with(['student:id,name,mobile,status', 'campaign.template'])
            ->where(function ($q) use ($variants): void {
                $q->whereIn('phone', $variants)
                    ->orWhereHas('student', fn ($sq) => $sq->whereIn('mobile', $variants));
            })
            ->orderByDesc('updated_at')
            ->first();

        if (! $recipient || ! $recipient->student) {
            WhatsAppConversation::query()->where('phone', $phone)->delete();

            return;
        }

        $student = $recipient->student;
        $contact = $this->contacts->resolve($phone);

        if ($contact->kind === WhatsAppContactKind::Unknown && $student->status !== null) {
            $kind = $student->status === StudentStatus::Enquiry
                ? WhatsAppContactKind::Lead
                : WhatsAppContactKind::Student;
            $contact = new WhatsAppInboxContact((string) $student->name, $kind, [$kind], $student);
        }

        $leadStatus = null;
        if ($contact->kind === WhatsAppContactKind::Lead) {
            $rawStatus = Enquiry::query()
                ->where('student_id', $student->id)
                ->orderByDesc('id')
                ->value('latest_visit_status');
            $leadStatus = $rawStatus instanceof VisitStatus
                ? $rawStatus->value
                : (filled($rawStatus) ? (string) $rawStatus : null);
        }

        WhatsAppConversation::query()->updateOrCreate(
            ['phone' => $phone],
            [
                'student_id' => $student->id,
                'staff_user_id' => $contact->staff?->id,
                'contact_name' => mb_substr((string) $student->name, 0, 191),
                'phone_display' => $this->displayPhone($phone),
                'contact_kind' => $contact->kind->value,
                'contact_tags' => $contact->tagLabels(),
                'lead_status' => $leadStatus,
                'is_linked' => true,
                'last_message_id' => null,
                'last_direction' => 'outbound',
                'last_preview' => mb_substr('Template: '.($recipient->campaign?->template?->name ?? 'WhatsApp notice'), 0, 490),
                'last_at' => $recipient->sent_at ?? $recipient->updated_at ?? now(),
                'needs_reply' => false,
                'last_send_failed' => false,
                'session_expires_at' => null,
                'seen_by' => [],
            ],
        );
    }

    protected function displayPhone(string $phone): string
    {
        if (strlen($phone) === 12 && str_starts_with($phone, '91')) {
            return '+91 '.substr($phone, 2, 5).' '.substr($phone, 7);
        }

        return $phone;
    }
}
