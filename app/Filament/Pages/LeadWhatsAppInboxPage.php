<?php

namespace App\Filament\Pages;

use App\Enums\VisitStatus;
use App\Enums\WhatsAppContactKind;
use App\Models\Enquiry;
use App\Support\CrmNavigation;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

class LeadWhatsAppInboxPage extends WhatsAppInboxPage
{
    protected static bool $shouldRegisterNavigation = true;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static ?string $slug = 'lead-whatsapp-inbox';

    protected static ?int $navigationSort = 23;

    protected static string|UnitEnum|null $navigationGroup = CrmNavigation::GROUP_LEADS;

    protected function contactKind(): ?string
    {
        return WhatsAppContactKind::Lead->value;
    }

    protected function afterInboxLoaded(): void
    {
        $studentIds = collect($this->conversations)
            ->pluck('student_id')
            ->filter()
            ->map(fn (mixed $id): int => (int) $id)
            ->unique()
            ->values();

        if ($studentIds->isEmpty()) {
            return;
        }

        $statuses = Enquiry::query()
            ->whereIn('student_id', $studentIds)
            ->orderByDesc('id')
            ->get(['student_id', 'latest_visit_status'])
            ->unique('student_id')
            ->mapWithKeys(function (Enquiry $enquiry): array {
                $status = $enquiry->latest_visit_status instanceof VisitStatus
                    ? $enquiry->latest_visit_status
                    : VisitStatus::tryFrom((string) $enquiry->latest_visit_status);

                return [$enquiry->student_id => $status];
            });

        $this->conversations = array_map(function (array $conversation) use ($statuses): array {
            $status = $statuses->get((int) ($conversation['student_id'] ?? 0));
            $conversation['lead_status'] = $status?->value;
            $conversation['lead_status_label'] = $status?->label();

            return $conversation;
        }, $this->conversations);
    }

    public static function getNavigationLabel(): string
    {
        return 'WhatsApp inbox';
    }

    public function getTitle(): string
    {
        return 'WhatsApp inbox';
    }
}
