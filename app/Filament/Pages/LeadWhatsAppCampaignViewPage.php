<?php

namespace App\Filament\Pages;

use App\Enums\WhatsAppAudienceType;
use App\Enums\WhatsAppCampaignStatus;
use App\Models\WhatsAppCampaign;
use App\Services\WhatsAppCampaignService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;

class LeadWhatsAppCampaignViewPage extends Page
{
    protected static bool $shouldRegisterNavigation = false;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedMegaphone;

    protected static ?string $slug = 'lead-campaigns/{campaign}';

    public WhatsAppCampaign $campaign;

    public string $recipientFilter = 'all';

    public static function canAccess(): bool
    {
        return LeadWhatsAppCampaignsPage::canAccess();
    }

    public function mount(WhatsAppCampaign|int|string $campaign): void
    {
        $record = $campaign instanceof WhatsAppCampaign
            ? $campaign->load(['template'])
            : WhatsAppCampaign::query()
                ->with(['template'])
                ->findOrFail($campaign);

        abort_unless($record->audience_type === WhatsAppAudienceType::Leads, 404);

        if (! LeadWhatsAppCampaignsPage::userCanSendAllLeads() && (int) $record->created_by !== (int) Auth::id()) {
            abort(403);
        }

        $this->campaign = $record;
    }

    public function getTitle(): string
    {
        return $this->campaign->name;
    }

    public function getSubheading(): ?string
    {
        $done = (int) $this->campaign->sent_count + (int) $this->campaign->failed_count;
        $status = $this->campaign->status?->label() ?? 'Draft';

        return $status.' · '.$done.' of '.$this->campaign->total_recipients.' processed';
    }

    public function refreshProgress(): void
    {
        $this->campaign->refresh()->load(['template']);
    }

    public function setRecipientFilter(string $filter): void
    {
        $this->recipientFilter = in_array($filter, ['all', 'failed', 'pending', 'sent'], true) ? $filter : 'all';
    }

    /**
     * @return \Illuminate\Database\Eloquent\Collection<int, \App\Models\WhatsAppCampaignRecipient>
     */
    public function visibleRecipients(): \Illuminate\Database\Eloquent\Collection
    {
        $query = \App\Models\WhatsAppCampaignRecipient::query()
            ->with(['student:id,name'])
            ->where('whatsapp_campaign_id', $this->campaign->id);

        if ($this->recipientFilter !== 'all') {
            $query->where('status', $this->recipientFilter);
        }

        return $query
            ->orderByRaw("CASE WHEN status = 'failed' THEN 0 WHEN status = 'processing' THEN 1 WHEN status = 'pending' THEN 2 ELSE 3 END")
            ->orderByDesc('id')
            ->limit(100)
            ->get();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('back')
                ->label('Back to lead campaigns')
                ->url(LeadWhatsAppCampaignsPage::getUrl())
                ->color('gray'),
            Action::make('pauseSending')
                ->label('Pause')
                ->color('warning')
                ->visible(fn (): bool => in_array($this->campaign->status, [
                    WhatsAppCampaignStatus::Queued,
                    WhatsAppCampaignStatus::Running,
                ], true))
                ->requiresConfirmation()
                ->modalHeading('Pause this lead campaign?')
                ->modalDescription('Pending leads will stop receiving messages until you click Send / resume.')
                ->action(function (): void {
                    $this->campaign->update(['status' => WhatsAppCampaignStatus::Paused]);
                    Notification::make()->title('Campaign paused')->warning()->send();
                    $this->refreshProgress();
                }),
            Action::make('sendNow')
                ->label('Send / resume')
                ->visible(fn (): bool => in_array($this->campaign->status, [
                    WhatsAppCampaignStatus::Draft,
                    WhatsAppCampaignStatus::Paused,
                ], true))
                ->requiresConfirmation()
                ->action(function (): void {
                    try {
                        app(WhatsAppCampaignService::class)->queueCampaign($this->campaign, Auth::user(), wait: false);
                        Notification::make()->title('Sending started')->success()->send();
                    } catch (\RuntimeException $exception) {
                        Notification::make()->title('Cannot send campaign')->body($exception->getMessage())->danger()->send();
                    }

                    $this->refreshProgress();
                }),
            Action::make('deletePaused')
                ->label('Delete paused campaign')
                ->icon('heroicon-o-trash')
                ->color('danger')
                ->visible(fn (): bool => $this->campaign->status === WhatsAppCampaignStatus::Paused)
                ->requiresConfirmation()
                ->modalHeading('Delete this paused campaign?')
                ->modalDescription('This removes the campaign, all pending/sent recipients, and all CRM inbox messages sent under this campaign. Inbound replies and other campaigns stay untouched.')
                ->action(function (): void {
                    app(WhatsAppCampaignService::class)->deletePausedCampaign($this->campaign);
                    Notification::make()->title('Paused campaign deleted')->success()->send();
                    $this->redirect(LeadWhatsAppCampaignsPage::getUrl());
                }),
        ];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.pages.partials.lead-whatsapp-campaign-view')
                ->viewData(fn (): array => [
                    'campaign' => $this->campaign,
                    'recipients' => $this->visibleRecipients(),
                    'recipientFilter' => $this->recipientFilter,
                ]),
        ]);
    }
}
