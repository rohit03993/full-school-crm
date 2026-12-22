<?php

namespace App\Filament\Pages;

use App\Enums\CrmPermission;
use App\Enums\LeadSource;
use App\Enums\LicenseFeature;
use App\Filament\Concerns\RequiresCrmPermission;
use App\Filament\Resources\Enquiries\EnquiryResource;
use App\Models\Enquiry;
use App\Models\LeadSquaredSyncRun;
use App\Services\CentralTeamLeadDeduplicationService;
use App\Services\LeadSquaredSyncSettingsService;
use App\Support\CrmHint;
use App\Support\CrmMenuLabels;
use App\Support\CrmNavigation;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

class LeadSquaredSyncPage extends Page
{
    use RequiresCrmPermission;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowPathRoundedSquare;

    protected static ?string $slug = 'leadsquared-sync';

    protected static ?int $navigationSort = 51;

    protected static string|UnitEnum|null $navigationGroup = CrmNavigation::GROUP_LEADS;

    public ?string $freshApiKey = null;

    protected static function requiredCrmPermission(): CrmPermission
    {
        return CrmPermission::LeadsImport;
    }

    protected static function requiredLicenseFeature(): ?LicenseFeature
    {
        return LicenseFeature::Enquiries;
    }

    public static function getNavigationLabel(): string
    {
        return CrmMenuLabels::leadSquaredSync();
    }

    public function getTitle(): string
    {
        return CrmMenuLabels::leadSquaredSync();
    }

    public function getSubheading(): ?string
    {
        return CrmHint::text('leads.leadsquared_sync');
    }

    public static function getNavigationTooltip(): ?string
    {
        return CrmHint::navigationTooltip('leads.leadsquared_sync');
    }

    public function generateKey(LeadSquaredSyncSettingsService $settings): void
    {
        $this->freshApiKey = $settings->rotateKey();

        Notification::make()
            ->title('New Central Team sync key created')
            ->body('Copy this key into your Chrome extension now. For security, it will not be shown again once you leave this page.')
            ->success()
            ->send();
    }

    public function toggleEnabled(LeadSquaredSyncSettingsService $settings): void
    {
        if (! $settings->hasKey() && ! $settings->isEnabled()) {
            $this->freshApiKey = $settings->rotateKey();

            Notification::make()
                ->title('Central Team sync enabled')
                ->body('A new API key was generated — paste it into the Chrome extension.')
                ->success()
                ->send();

            return;
        }

        $next = ! $settings->isEnabled();
        $settings->setEnabled($next);

        Notification::make()
            ->title($next ? 'Central Team sync enabled' : 'Central Team sync paused')
            ->body($next
                ? 'Your Chrome extension can now push Central Team leads into All leads.'
                : 'Incoming Central Team sync requests are paused until you turn this back on.')
            ->success()
            ->send();
    }

    public function mergeDuplicates(CentralTeamLeadDeduplicationService $deduplicator): void
    {
        $result = $deduplicator->deduplicate();

        if ($result['duplicates_removed'] > 0) {
            Notification::make()
                ->title('Duplicate leads merged')
                ->body("Merged {$result['duplicates_removed']} duplicate lead(s) across {$result['groups_merged']} mobile number(s). Every captured detail was preserved.")
                ->success()
                ->send();

            return;
        }

        Notification::make()
            ->title('No duplicate Central Team leads found')
            ->body('Every Central Team mobile number already appears only once.')
            ->info()
            ->send();
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.pages.partials.leadsquared-sync')
                ->viewData(function (): array {
                    $settings = app(LeadSquaredSyncSettingsService::class);

                    $fromLeadSquaredCount = Enquiry::query()
                        ->activeLeads()
                        ->where('lead_source', LeadSource::LeadSquared->value)
                        ->count();

                    $overlapCount = Enquiry::query()
                        ->activeLeads()
                        ->where('lead_source', '!=', LeadSource::LeadSquared->value)
                        ->whereNotNull('leadsquared_prospect_id')
                        ->count();

                    $recentRuns = LeadSquaredSyncRun::query()
                        ->latest()
                        ->limit(15)
                        ->get();

                    $skippedRows = [];
                    $seenSkipped = [];
                    foreach (LeadSquaredSyncRun::query()->where('invalid_count', '>', 0)->latest()->limit(30)->get() as $run) {
                        $samples = is_array($run->sample_results) ? $run->sample_results : [];
                        foreach ($samples as $sample) {
                            if (! is_array($sample) || ($sample['status'] ?? null) !== 'invalid') {
                                continue;
                            }
                            $name = trim((string) ($sample['name'] ?? 'Unknown'));
                            $mobile = trim((string) ($sample['mobile'] ?? ''));
                            $key = mb_strtolower($name.'|'.$mobile);
                            if (isset($seenSkipped[$key])) {
                                continue;
                            }
                            $seenSkipped[$key] = true;
                            $skippedRows[] = [
                                'name' => $name,
                                'mobile' => $mobile !== '' ? $mobile : '—',
                                'reason' => (string) ($sample['reason'] ?? 'Missing or invalid 10-digit Indian mobile.'),
                                'when' => $run->created_at?->format('d M Y, h:i A'),
                            ];
                            if (count($skippedRows) >= 50) {
                                break 2;
                            }
                        }
                    }

                    return [
                        'enabled' => $settings->isEnabled(),
                        'hasKey' => $settings->hasKey(),
                        'keyPreview' => $settings->keyPreview(),
                        'keyRotatedAt' => $settings->keyRotatedAt(),
                        'lastSyncAt' => $settings->lastSyncAt(),
                        'freshApiKey' => $this->freshApiKey,
                        'crmBaseUrl' => rtrim(url('/'), '/'),
                        'syncEndpointUrl' => route('api.leadsquared.sync'),
                        'extensionDownloadUrl' => route('admin.leadsquared.extension.download'),
                        'allLeadsUrl' => EnquiryResource::getUrl('index'),
                        'fromLeadSquaredCount' => $fromLeadSquaredCount,
                        'overlapCount' => $overlapCount,
                        'duplicateCount' => app(CentralTeamLeadDeduplicationService::class)->countDuplicateEnquiries(),
                        'recentRuns' => $recentRuns,
                        'skippedRows' => $skippedRows,
                    ];
                }),
        ]);
    }
}
