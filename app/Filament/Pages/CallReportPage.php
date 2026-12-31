<?php

namespace App\Filament\Pages;

use App\Enums\CallStatus;
use App\Enums\CrmPermission;
use App\Enums\EnrolledCallPurpose;
use App\Enums\LicenseFeature;
use App\Enums\VisitStatus;
use App\Support\CrmAccess;
use App\Support\FeatureGate;
use App\Services\CallReportService;
use App\Support\CrmHint;
use App\Support\CrmMenuLabels;
use App\Support\CrmNavigation;
use App\Support\CrmPagination;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

class CallReportPage extends Page
{
    use WithPagination;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static ?string $navigationLabel = null;

    protected static ?string $title = null;

    protected static ?int $navigationSort = 35;

    public static function getNavigationLabel(): string
    {
        return CrmMenuLabels::callReport();
    }

    public function getTitle(): string
    {
        return CrmMenuLabels::callReport();
    }

    protected static string|UnitEnum|null $navigationGroup = CrmNavigation::GROUP_LEADS;

    public static function canAccess(): bool
    {
        if (! FeatureGate::enabled(LicenseFeature::Calls)) {
            return false;
        }

        return CrmAccess::canAny(Auth::user(), CrmPermission::LeadsCall, CrmPermission::ReportsView);
    }

    public function getSubheading(): ?string
    {
        return CrmHint::text('call.report');
    }

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('exportCsv')
                ->label(fn (): string => 'Export CSV'.(
                    ($this->summary['total'] ?? 0) > 0
                        ? ' ('.$this->summary['total'].')'
                        : ''
                ))
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('primary')
                ->action(fn (CallReportService $report): StreamedResponse => $this->exportCsv($report)),
        ];
    }

    public string $dateFrom = '';

    public string $dateTo = '';

    public string $callScope = 'leads';

    public string $connectionFilter = 'all';

    public ?string $callStatusFilter = null;

    public ?string $visitStatusFilter = null;

    public string $callTypeFilter = 'all';

    public ?string $purposeFilter = null;

    public string $search = '';

    public ?int $staffUserId = null;

    public int $perPage = CrmPagination::PER_PAGE;

    /**
     * @var list<array<string, int|string|null>>
     */
    public array $callers = [];

    /**
     * @var array{
     *     total: int,
     *     connected: int,
     *     not_connected: int,
     *     new_calls: int,
     *     followup_calls: int,
     *     talk_seconds: int,
     *     talk_time_label: string,
     *     avg_talk_seconds: int,
     *     avg_talk_label: string,
     *     visit_scheduled: int
     * }
     */
    public array $summary = [
        'total' => 0,
        'connected' => 0,
        'not_connected' => 0,
        'new_calls' => 0,
        'followup_calls' => 0,
        'talk_seconds' => 0,
        'talk_time_label' => '0s',
        'avg_talk_seconds' => 0,
        'avg_talk_label' => '—',
        'visit_scheduled' => 0,
    ];

    public bool $canViewAllStaff = false;

    public bool $detailOpen = false;

    public string $detailTitle = '';

    public int $detailTotal = 0;

    /**
     * @var list<array{student_id: int, name: string, mobile: string, father: string, school: string, meta: string, url: string}>
     */
    public array $detailRows = [];

    public function mount(CallReportService $report): void
    {
        $this->canViewAllStaff = $report->canViewAllStaff(Auth::user());
        $this->applyDefaultDates();
        $this->loadReport($report);
    }

    public function updatedDateFrom(): void
    {
        $this->resetPage();
        $this->loadReport(app(CallReportService::class));
    }

    public function updatedDateTo(): void
    {
        $this->resetPage();
        $this->loadReport(app(CallReportService::class));
    }

    public function updatedConnectionFilter(): void
    {
        $this->resetPage();
        $this->loadReport(app(CallReportService::class));
    }

    public function updatedCallStatusFilter(): void
    {
        $this->resetPage();
        $this->loadReport(app(CallReportService::class));
    }

    public function updatedVisitStatusFilter(): void
    {
        $this->resetPage();
        $this->loadReport(app(CallReportService::class));
    }

    public function updatedCallTypeFilter(): void
    {
        $this->resetPage();
        $this->loadReport(app(CallReportService::class));
    }

    public function setCallScope(string $scope): void
    {
        if (! in_array($scope, ['leads', 'all', 'enrolled'], true)) {
            return;
        }

        $this->callScope = $scope;
        if ($scope === 'leads') {
            $this->purposeFilter = null;
        }
        $this->resetPage();
        $this->loadReport(app(CallReportService::class));
    }

    public function setDatePreset(string $preset): void
    {
        [$from, $to] = match ($preset) {
            'today' => [today()->toDateString(), today()->toDateString()],
            'yesterday' => [today()->subDay()->toDateString(), today()->subDay()->toDateString()],
            '7d' => [today()->subDays(6)->toDateString(), today()->toDateString()],
            '30d' => [today()->subDays(29)->toDateString(), today()->toDateString()],
            'month' => [today()->startOfMonth()->toDateString(), today()->toDateString()],
            default => [$this->dateFrom, $this->dateTo],
        };

        $this->dateFrom = $from;
        $this->dateTo = $to;
        $this->resetPage();
        $this->loadReport(app(CallReportService::class));
    }

    public function updatedPurposeFilter(): void
    {
        if (filled($this->purposeFilter) && $this->callScope === 'leads') {
            $this->callScope = 'enrolled';
        }
        $this->resetPage();
        $this->loadReport(app(CallReportService::class));
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
        $this->loadReport(app(CallReportService::class));
    }

    public function updatedStaffUserId(): void
    {
        $this->resetPage();
        $this->loadReport(app(CallReportService::class));
    }

    public function resetFilters(): void
    {
        $this->callScope = 'leads';
        $this->connectionFilter = 'all';
        $this->callStatusFilter = null;
        $this->visitStatusFilter = null;
        $this->callTypeFilter = 'all';
        $this->purposeFilter = null;
        $this->search = '';
        $this->staffUserId = null;
        $this->applyDefaultDates();
        $this->resetPage();
        $this->loadReport(app(CallReportService::class));
    }

    public function exportCsv(CallReportService $report): StreamedResponse
    {
        $filters = $this->reportFilters($report);
        $viewer = Auth::user();
        $filename = 'call-report-'.$filters['from'].'-to-'.$filters['to'].'.csv';

        return response()->streamDownload(function () use ($report, $filters, $viewer): void {
            $handle = fopen('php://output', 'w');
            // Excel-friendly UTF-8
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, [
                'Called at',
                'Student',
                'Mobile',
                'Staff',
                'Status',
                'Direction',
                'Purpose',
                'Visit status set to',
                'Notes',
            ]);

            $report->filteredQueryForExport($filters, $viewer)
                ->with(['student', 'staff'])
                ->orderByDesc('called_at')
                ->chunk(200, function ($calls) use ($handle, $viewer): void {
                    foreach ($calls as $call) {
                        fputcsv($handle, \App\Support\ReportCsvExporter::sanitizeRow([
                            $call->called_at?->format('Y-m-d H:i:s'),
                            $call->student?->name,
                            CrmAccess::studentMobileLabel($viewer, $call->student?->mobile),
                            $call->staff?->name,
                            $call->call_status?->label(),
                            $call->call_direction?->label(),
                            $call->call_purpose?->label() ?? '',
                            $call->visit_status_changed_to?->label() ?? '',
                            $call->call_notes,
                        ]));
                    }
                });

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    protected function applyDefaultDates(): void
    {
        $this->dateFrom = today()->subDays(6)->toDateString();
        $this->dateTo = today()->toDateString();
    }

    protected function loadReport(CallReportService $report): void
    {
        $viewer = Auth::user();
        $filters = $report->normalizeFilters([
            'from' => $this->dateFrom,
            'to' => $this->dateTo,
            'scope' => $this->callScope,
            'connection' => $this->connectionFilter,
            'call_status' => $this->callStatusFilter,
            'visit_status' => $this->visitStatusFilter,
            'call_type' => $this->callTypeFilter,
            'purpose' => $this->purposeFilter,
            'search' => $this->search,
            'staff_user_id' => $this->staffUserId,
        ], $viewer);

        $this->dateFrom = $filters['from'];
        $this->dateTo = $filters['to'];
        $this->callScope = $filters['scope'];
        $this->summary = $report->summary($filters, $viewer);
        $this->callers = $report->callerProductivity($filters, $viewer);
    }

    public function openCallerDetail(int $userId, string $metric): void
    {
        $viewer = Auth::user();

        if (! $viewer) {
            return;
        }

        if (! $this->canViewAllStaff && $userId !== $viewer->id) {
            return;
        }

        $list = app(CallReportService::class)->callerMetricList($userId, $metric, [
            'from' => $this->dateFrom,
            'to' => $this->dateTo,
            'scope' => $this->callScope,
        ], $viewer);

        $this->detailTitle = $list['title'];
        $this->detailTotal = $list['total'];
        $this->detailRows = array_map(function (array $row): array {
            $canOpen = (bool) ($row['can_view_profile'] ?? true);
            $row['url'] = $canOpen && filled($row['student_id'] ?? null)
                ? StudentProfilePage::getUrl(['record' => $row['student_id']])
                : '';

            return $row;
        }, $list['rows']);
        $this->detailOpen = $list['title'] !== '';
    }

    public function closeCallerDetail(): void
    {
        $this->detailOpen = false;
    }

    public function showCaller(int $userId): void
    {
        if (! $this->canViewAllStaff) {
            return;
        }

        $this->staffUserId = $this->staffUserId === $userId ? null : $userId;
        $this->resetPage();
        $this->loadReport(app(CallReportService::class));
    }

    /**
     * @return array<string, mixed>
     */
    protected function reportFilters(CallReportService $report): array
    {
        return $report->normalizeFilters([
            'from' => $this->dateFrom,
            'to' => $this->dateTo,
            'scope' => $this->callScope,
            'connection' => $this->connectionFilter,
            'call_status' => $this->callStatusFilter,
            'visit_status' => $this->visitStatusFilter,
            'call_type' => $this->callTypeFilter,
            'purpose' => $this->purposeFilter,
            'search' => $this->search,
            'staff_user_id' => $this->staffUserId,
        ], Auth::user());
    }

    protected function callsPaginator(CallReportService $report): LengthAwarePaginator
    {
        return $report->calls($this->reportFilters($report), Auth::user(), page: $this->getPage());
    }

    public function content(Schema $schema): Schema
    {
        $report = app(CallReportService::class);

        return $schema->components([
            View::make('filament.pages.partials.call-report')
                ->viewData(function () use ($report): array {
                    $calls = $this->callsPaginator($report);

                    return [
                        'callScope' => $this->callScope,
                        'summary' => $this->summary,
                        'callers' => $this->callers,
                        'staffUserId' => $this->staffUserId,
                        'dateFrom' => $this->dateFrom,
                        'dateTo' => $this->dateTo,
                        'detailOpen' => $this->detailOpen,
                        'detailTitle' => $this->detailTitle,
                        'detailTotal' => $this->detailTotal,
                        'detailRows' => $this->detailRows,
                        'calls' => $calls,
                        'canViewAllStaff' => $this->canViewAllStaff,
                        'staffOptions' => $report->staffOptions(),
                        'notConnectedOptions' => CallStatus::notConnectedOptions(),
                        'visitStatusOptions' => collect(VisitStatus::cases())
                            ->mapWithKeys(fn (VisitStatus $status): array => [$status->value => $status->label()])
                            ->all(),
                        'purposeOptions' => EnrolledCallPurpose::options(),
                        'reportService' => $report,
                        'firstCallIds' => $report->firstCallIdsFor($calls),
                    ];
                }),
        ]);
    }
}
