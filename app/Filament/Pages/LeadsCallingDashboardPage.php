<?php

namespace App\Filament\Pages;

use App\Enums\CrmPermission;
use App\Enums\LicenseFeature;
use App\Filament\Resources\Enquiries\EnquiryResource;
use App\Models\LeadImport;
use App\Models\User;
use App\Services\CallReportService;
use App\Services\LeadsCallingDashboardService;
use App\Support\CrmAccess;
use App\Support\CrmMenuLabels;
use App\Support\CrmNavigation;
use App\Support\FeatureGate;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

class LeadsCallingDashboardPage extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedPresentationChartLine;

    protected static ?string $navigationLabel = null;

    protected static ?string $title = null;

    protected static ?int $navigationSort = 15;

    protected static string|UnitEnum|null $navigationGroup = CrmNavigation::GROUP_LEADS;

    protected static ?string $slug = 'leads-calling-dashboard';

    public string $datePreset = '30d';

    public string $customFrom = '';

    public string $customTo = '';

    public string $activeSection = 'overview';

    public string $search = '';

    public string $slaMode = 'untouched';

    public ?int $slaStaffId = null;

    public ?int $importId = null;

    public static function getNavigationLabel(): string
    {
        return CrmMenuLabels::leadsCallingDashboard();
    }

    public function getTitle(): string
    {
        return 'Leads & Calling Command Center';
    }

    public function getSubheading(): ?string
    {
        return 'Full marketing funnel, channel ROI, booked campus visits, converted admissions, and calling team SLA health.';
    }

    public static function canAccess(): bool
    {
        if (! FeatureGate::enabled(LicenseFeature::Enquiries)) {
            return false;
        }

        return CrmAccess::canAny(Auth::user(), CrmPermission::LeadsViewAll, CrmPermission::ReportsView);
    }

    public function mount(): void
    {
        $this->customFrom = today()->subDays(29)->toDateString();
        $this->customTo = today()->toDateString();
    }

    public function setDatePreset(string $preset): void
    {
        if (! in_array($preset, ['today', 'yesterday', '7d', '30d', 'month', 'all', 'custom'], true)) {
            return;
        }

        $this->datePreset = $preset;
    }

    public function setActiveSection(string $section): void
    {
        if (! in_array($section, ['overview', 'visits_booked', 'converted', 'sla_risk'], true)) {
            return;
        }

        $this->activeSection = $section;
        $this->search = '';
    }

    public function setSlaView(string $mode, ?int $staffId = null): void
    {
        $this->slaMode = in_array($mode, ['untouched', 'overdue'], true) ? $mode : 'untouched';
        $this->slaStaffId = $staffId;
        $this->activeSection = 'sla_risk';
    }

    public function reclaimLeads(string $mode = 'untouched', ?int $fromStaffId = null): void
    {
        $actor = Auth::user();

        if (! $actor instanceof User || ! CrmAccess::can($actor, CrmPermission::LeadsReassign)) {
            Notification::make()
                ->title('Permission required')
                ->body('Only managers or super admins can reclaim assigned leads.')
                ->warning()
                ->send();

            return;
        }

        $count = app(LeadsCallingDashboardService::class)->reclaimStaleLeads(
            $actor,
            $mode,
            $fromStaffId,
        );

        Notification::make()
            ->title($count > 0 ? 'Stale leads reclaimed' : 'No stale leads to reclaim')
            ->body($count > 0
                ? number_format($count).' lead(s) moved back to Unassigned — ready to distribute via Round-Robin.'
                : 'No matching untouched or overdue leads were found.')
            ->success()
            ->send();
    }

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        $actions = [];

        if (EnquiryResource::canAccess()) {
            $actions[] = Action::make('openAllLeads')
                ->label('All Leads')
                ->icon(Heroicon::OutlinedInboxStack)
                ->color('gray')
                ->url(EnquiryResource::getUrl('index'));
        }

        if (CallReportPage::canAccess()) {
            $actions[] = Action::make('openCallReport')
                ->label('Call Report')
                ->icon(Heroicon::OutlinedChartBar)
                ->color('primary')
                ->url(CallReportPage::getUrl());
        }

        return $actions;
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.pages.partials.leads-calling-dashboard')
                ->viewData(function (): array {
                    $service = app(LeadsCallingDashboardService::class);
                    $range = $service->resolveDateRange($this->datePreset, $this->customFrom, $this->customTo);
                    $from = $range['from'];
                    $to = $range['to'];

                    $funnel = $service->funnel($from, $to, importId: $this->importId);
                    $lostReasons = $this->activeSection === 'overview'
                        ? $service->lostReasonBreakdown($from, $to, $this->importId)
                        : [];
                    $importOptions = LeadImport::query()
                        ->latest()
                        ->limit(50)
                        ->pluck('original_filename', 'id')
                        ->all();
                    $sla = $service->slaSummary();
                    $visitBooked = $service->visitBookedLeads(
                        $this->activeSection === 'visits_booked' ? $this->search : null,
                        $this->activeSection === 'visits_booked' ? 50 : 1,
                    );
                    $converted = $service->convertedLeads(
                        $from,
                        $to,
                        $this->activeSection === 'converted' ? $this->search : null,
                        $this->activeSection === 'converted' ? 50 : 1,
                    );

                    $sources = $this->activeSection === 'overview'
                        ? $service->sourceBreakdown($from, $to, $this->importId)
                        : [];

                    $teamBoard = [];
                    if ($this->activeSection === 'overview' && Auth::user() instanceof User) {
                        $callReport = app(CallReportService::class);
                        $reportFilters = $callReport->normalizeFilters([
                            'from' => ($from ?? today()->subDays(29))->toDateString(),
                            'to' => ($to ?? today())->toDateString(),
                            'scope' => 'leads',
                        ], Auth::user());
                        $teamBoard = $callReport->callerProductivity($reportFilters, Auth::user(), leadsOnly: true);
                    }

                    $slaLeads = $this->activeSection === 'sla_risk'
                        ? $service->slaLeads($this->slaMode, $this->slaStaffId)
                        : [];

                    return [
                        'datePreset' => $this->datePreset,
                        'rangeLabel' => $range['label'],
                        'activeSection' => $this->activeSection,
                        'funnel' => $funnel,
                        'lostReasons' => $lostReasons,
                        'importOptions' => $importOptions,
                        'importId' => $this->importId,
                        'sources' => $sources,
                        'teamBoard' => $teamBoard,
                        'visitBooked' => $visitBooked,
                        'converted' => $converted,
                        'sla' => $sla,
                        'slaMode' => $this->slaMode,
                        'slaStaffId' => $this->slaStaffId,
                        'slaLeads' => $slaLeads,
                        'canReassign' => CrmAccess::can(Auth::user(), CrmPermission::LeadsReassign),
                        'allLeadsUrl' => EnquiryResource::canAccess() ? EnquiryResource::getUrl('index') : null,
                        'callReportUrl' => CallReportPage::canAccess() ? CallReportPage::getUrl() : null,
                    ];
                }),
        ]);
    }
}
