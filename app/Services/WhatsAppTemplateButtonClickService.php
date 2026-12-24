<?php

namespace App\Services;

use App\Enums\MetaWhatsAppMessageDirection;
use App\Models\MetaWhatsAppMessage;
use App\Models\MetaWhatsAppTemplate;
use App\Models\WhatsAppCampaign;
use App\Models\WhatsAppCampaignRecipient;
use App\Models\WhatsAppTemplateButtonClick;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class WhatsAppTemplateButtonClickService
{
    /**
     * Safely record a Meta template Quick Reply button tap from an inbound webhook.
     *
     * @param  array<string, mixed>  $message
     */
    public function recordFromInbound(string $from, array $message, MetaWhatsAppMessage $inboundRecord): ?WhatsAppTemplateButtonClick
    {
        if (strtolower((string) ($message['type'] ?? $inboundRecord->message_type ?? '')) !== 'button') {
            return null;
        }

        $buttonText = trim((string) data_get($message, 'button.text', $inboundRecord->body_preview ?? ''));
        $buttonPayload = trim((string) data_get($message, 'button.payload', ''));

        if ($buttonText === '' || $buttonText === '[button]') {
            return null;
        }

        $contextWamid = trim((string) data_get($message, 'context.id', ''));
        $inboundWamid = trim((string) ($message['id'] ?? $inboundRecord->wamid ?? ''));
        $phone = $this->normalizePhone($inboundRecord->phone ?: $from);

        $outbound = $this->resolveOutboundMessage($contextWamid, $phone);

        if ($outbound === null || blank($outbound->template_name)) {
            return null;
        }

        $templateName = trim((string) $outbound->template_name);
        $campaignRecipientId = $outbound->whatsapp_campaign_recipient_id ? (int) $outbound->whatsapp_campaign_recipient_id : null;
        $campaignId = $campaignRecipientId
            ? WhatsAppCampaignRecipient::query()->whereKey($campaignRecipientId)->value('whatsapp_campaign_id')
            : null;

        $metaTemplateId = $this->resolveMetaTemplateId($templateName, $outbound->language);
        $studentId = $inboundRecord->student_id ?? $outbound->student_id;

        $clickedAt = $this->resolveClickedAt($message, $inboundRecord);

        $attributes = [
            'meta_whatsapp_template_id' => $metaTemplateId,
            'template_name' => $templateName,
            'whatsapp_campaign_id' => $campaignId ? (int) $campaignId : null,
            'whatsapp_campaign_recipient_id' => $campaignRecipientId,
            'outbound_message_id' => $outbound->id,
            'inbound_message_id' => $inboundRecord->id,
            'student_id' => $studentId ? (int) $studentId : null,
            'phone' => $phone,
            'button_text' => mb_substr($buttonText, 0, 120),
            'button_payload' => $buttonPayload !== '' ? mb_substr($buttonPayload, 0, 255) : null,
            'context_wamid' => $contextWamid !== '' ? mb_substr($contextWamid, 0, 191) : null,
            'clicked_at' => $clickedAt,
        ];

        if ($inboundWamid !== '') {
            return WhatsAppTemplateButtonClick::query()->firstOrCreate(
                ['inbound_wamid' => mb_substr($inboundWamid, 0, 191)],
                $attributes,
            );
        }

        return WhatsAppTemplateButtonClick::query()->create($attributes);
    }

    /**
     * Backfill past Quick Reply clicks already stored in meta_whatsapp_messages.
     */
    public function backfillFromInboundMessages(int $limit = 1000): int
    {
        $recorded = 0;

        $messages = MetaWhatsAppMessage::query()
            ->where('direction', MetaWhatsAppMessageDirection::Inbound->value)
            ->where('message_type', 'button')
            ->whereNotIn('id', WhatsAppTemplateButtonClick::query()->whereNotNull('inbound_message_id')->select('inbound_message_id'))
            ->orderBy('id')
            ->limit($limit)
            ->get();

        foreach ($messages as $inbound) {
            $payload = is_array($inbound->payload) ? $inbound->payload : [];
            if ($this->recordFromInbound((string) $inbound->phone, $payload, $inbound) !== null) {
                $recorded++;
            }
        }

        return $recorded;
    }

    /**
     * @return array{
     *     total_sent: int,
     *     total_clicks: int,
     *     unique_clickers: int,
     *     no_reply: int,
     *     buttons: list<array{label: string, count: int, percent: float}>
     * }
     */
    public function summary(?int $metaTemplateId = null, ?int $campaignId = null): array
    {
        $base = $this->scopedQuery($metaTemplateId, $campaignId);

        $totalClicks = (clone $base)->count();
        $uniqueClickers = (clone $base)->distinct('phone')->count('phone');

        $buttonCounts = (clone $base)
            ->selectRaw('button_text, COUNT(*) as click_count')
            ->groupBy('button_text')
            ->orderByDesc('click_count')
            ->get();

        $totalSent = $this->totalSentCount($metaTemplateId, $campaignId);
        $denominator = $totalSent > 0 ? $totalSent : max($totalClicks, 1);

        $buttons = $buttonCounts->map(static fn ($row): array => [
            'label' => (string) $row->button_text,
            'count' => (int) $row->click_count,
            'percent' => round(((int) $row->click_count / $denominator) * 100, 1),
        ])->values()->all();

        // Include configured quick-reply buttons with 0 clicks so admins see every button option.
        if ($metaTemplateId !== null) {
            $template = MetaWhatsAppTemplate::query()->find($metaTemplateId);
            if ($template !== null) {
                $existingLabels = array_map(static fn (array $b): string => mb_strtolower($b['label']), $buttons);
                foreach ($this->configuredQuickReplyLabels($template) as $label) {
                    if (! in_array(mb_strtolower($label), $existingLabels, true)) {
                        $buttons[] = ['label' => $label, 'count' => 0, 'percent' => 0.0];
                    }
                }
            }
        }

        return [
            'total_sent' => $totalSent,
            'total_clicks' => $totalClicks,
            'unique_clickers' => $uniqueClickers,
            'no_reply' => max(0, $totalSent - $uniqueClickers),
            'buttons' => $buttons,
        ];
    }

    public function scopedQuery(?int $metaTemplateId = null, ?int $campaignId = null): Builder
    {
        $query = WhatsAppTemplateButtonClick::query();

        if ($campaignId !== null) {
            return $query->where('whatsapp_campaign_id', $campaignId);
        }

        if ($metaTemplateId !== null) {
            $templateName = MetaWhatsAppTemplate::query()->whereKey($metaTemplateId)->value('name');

            return $query->where(function (Builder $q) use ($metaTemplateId, $templateName): void {
                $q->where('meta_whatsapp_template_id', $metaTemplateId);
                if (filled($templateName)) {
                    $q->orWhere('template_name', $templateName);
                }
            });
        }

        return $query->whereRaw('1 = 0');
    }

    protected function totalSentCount(?int $metaTemplateId, ?int $campaignId): int
    {
        if ($campaignId !== null) {
            return (int) (WhatsAppCampaign::query()->whereKey($campaignId)->value('sent_count') ?? 0);
        }

        if ($metaTemplateId !== null) {
            $templateName = MetaWhatsAppTemplate::query()->whereKey($metaTemplateId)->value('name');
            if (filled($templateName)) {
                return MetaWhatsAppMessage::query()
                    ->where('direction', MetaWhatsAppMessageDirection::Outbound->value)
                    ->where('template_name', $templateName)
                    ->whereNotIn('status', ['failed'])
                    ->count();
            }
        }

        return 0;
    }

    /**
     * @return list<string>
     */
    protected function configuredQuickReplyLabels(MetaWhatsAppTemplate $template): array
    {
        $labels = [];

        foreach ($template->components ?? [] as $component) {
            if (! is_array($component) || strtoupper((string) ($component['type'] ?? '')) !== 'BUTTONS') {
                continue;
            }

            foreach ($component['buttons'] ?? [] as $button) {
                if (! is_array($button)) {
                    continue;
                }

                if (strtoupper((string) ($button['type'] ?? '')) === 'QUICK_REPLY' && filled($button['text'] ?? null)) {
                    $labels[] = trim((string) $button['text']);
                }
            }
        }

        return $labels;
    }

    protected function resolveOutboundMessage(string $contextWamid, string $phone): ?MetaWhatsAppMessage
    {
        if ($contextWamid !== '') {
            $match = MetaWhatsAppMessage::query()
                ->where('direction', MetaWhatsAppMessageDirection::Outbound->value)
                ->where('wamid', $contextWamid)
                ->first();

            if ($match !== null) {
                return $match;
            }
        }

        if ($contextWamid === '' && $phone !== '') {
            return MetaWhatsAppMessage::query()
                ->where('direction', MetaWhatsAppMessageDirection::Outbound->value)
                ->where('phone', $phone)
                ->whereNotNull('template_name')
                ->where('created_at', '>=', now()->subDays(30))
                ->orderByDesc('id')
                ->first();
        }

        return null;
    }

    protected function resolveMetaTemplateId(string $templateName, ?string $language): ?int
    {
        $query = MetaWhatsAppTemplate::query()->where('name', $templateName);

        if (filled($language)) {
            $exact = (clone $query)->where('language', $language)->value('id');
            if ($exact !== null) {
                return (int) $exact;
            }
        }

        $first = $query->value('id');

        return $first !== null ? (int) $first : null;
    }

    /**
     * @param  array<string, mixed>  $message
     */
    protected function resolveClickedAt(array $message, MetaWhatsAppMessage $inboundRecord): Carbon
    {
        $ts = $message['timestamp'] ?? null;

        if (is_numeric($ts) && (int) $ts > 0) {
            return Carbon::createFromTimestamp((int) $ts);
        }

        return $inboundRecord->status_at ?? $inboundRecord->created_at ?? now();
    }

    protected function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        if (strlen($digits) === 10) {
            return '91'.$digits;
        }

        return $digits !== '' ? $digits : trim($phone);
    }
}
