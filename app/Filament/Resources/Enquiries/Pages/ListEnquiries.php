<?php

namespace App\Filament\Resources\Enquiries\Pages;

use App\Enums\CrmPermission;
use App\Enums\LeadSource;
use App\Enums\StudentStatus;
use App\Filament\Concerns\ShowsCrmPageHint;
use App\Filament\Pages\StudentSearchPage;
use App\Filament\Resources\Enquiries\EnquiryResource;
use App\Models\Enquiry;
use App\Models\Student;
use App\Models\User;
use App\Models\Visit;
use App\Services\LeadAssignmentService;
use App\Services\UncalledExcelLeadDeleteService;
use App\Support\CrmAccess;
use App\Support\CrmPagination;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\RenderHook;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\View\PanelsRenderHook;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class ListEnquiries extends ListRecords
{
    use ShowsCrmPageHint;

    public const TAB_COUNTS_CACHE_KEY = 'crm.enquiries.tab_counts.v3';

    public const ASSIGNED_CALLERS_CACHE_KEY = 'crm.enquiries.assigned_callers.v1';

    public const TAB_COUNTS_CACHE_SECONDS = 30;

    public static function flushTabCountsCache(): void
    {
        Cache::forget(self::TAB_COUNTS_CACHE_KEY);
        Cache::forget(self::ASSIGNED_CALLERS_CACHE_KEY);
    }

    public string $alreadyStudentsSearch = '';

    public string $alreadyStudentsSource = 'all';

    public int $alreadyStudentsPage = 1;

    public string $duplicatesSearch = '';

    public string $duplicatesKind = 'all';

    public int $duplicatesPage = 1;

    protected static function crmHintKey(): ?string
    {
        return 'enquiries.list';
    }

    protected static string $resource = EnquiryResource::class;

    public function getTablePerPageSessionKey(): string
    {
        return parent::getTablePerPageSessionKey().'.leads50';
    }

    public function updatedAlreadyStudentsSearch(): void
    {
        $this->alreadyStudentsPage = 1;
    }

    public function updatedAlreadyStudentsSource(): void
    {
        $this->alreadyStudentsPage = 1;
    }

    public function prevAlreadyStudentsPage(): void
    {
        $this->alreadyStudentsPage = max(1, $this->alreadyStudentsPage - 1);
    }

    public function nextAlreadyStudentsPage(): void
    {
        $this->alreadyStudentsPage++;
    }

    public function updatedDuplicatesSearch(): void
    {
        $this->duplicatesPage = 1;
    }

    public function updatedDuplicatesKind(): void
    {
        $this->duplicatesPage = 1;
    }

    public function prevDuplicatesPage(): void
    {
        $this->duplicatesPage = max(1, $this->duplicatesPage - 1);
    }

    public function nextDuplicatesPage(): void
    {
        $this->duplicatesPage++;
    }

    public function updatedActiveTab(): void
    {
        parent::updatedActiveTab();

        if ($this->activeTab === 'unassigned' && filled($this->tableFilters['meeting_with_user_id']['value'] ?? null)) {
            $this->tableFilters['meeting_with_user_id']['value'] = null;
        }
    }

    public function selectAssignedCaller(?int $staffId): void
    {
        $this->tableFilters['meeting_with_user_id']['value'] = $staffId !== null && $staffId > 0
            ? (string) $staffId
            : null;

        $this->resetPage();
    }

    /**
     * @return list<array{id: int, name: string, count: int}>
     */
    protected function assignedCallersBreakdown(): array
    {
        return Cache::remember(
            self::ASSIGNED_CALLERS_CACHE_KEY,
            self::TAB_COUNTS_CACHE_SECONDS,
            function (): array {
                $counts = Enquiry::query()
                    ->openPipelineLeads()
                    ->whereNotNull('calling_assigned_at')
                    ->whereNotNull('meeting_with_user_id')
                    ->select('meeting_with_user_id')
                    ->selectRaw('COUNT(*) as cnt')
                    ->groupBy('meeting_with_user_id')
                    ->toBase()
                    ->pluck('cnt', 'meeting_with_user_id');

                if ($counts->isEmpty()) {
                    return [];
                }

                $names = User::query()
                    ->whereIn('id', $counts->keys()->all())
                    ->pluck('name', 'id');

                $rows = [];
                foreach ($counts as $userId => $count) {
                    $uid = (int) $userId;
                    $rows[] = [
                        'id' => $uid,
                        'name' => (string) ($names[$uid] ?? 'Staff #'.$uid),
                        'count' => (int) $count,
                    ];
                }

                usort($rows, fn (array $a, array $b): int => ($b['count'] <=> $a['count']) ?: strcasecmp($a['name'], $b['name']));

                return $rows;
            },
        );
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                $this->getTabsContentComponent(),
                RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_BEFORE),
                View::make('filament.pages.partials.leads-total-breakdown')
                    ->visible(fn (): bool => in_array($this->activeTab, [null, '', 'all'], true))
                    ->viewData(function (): array {
                        $counts = $this->tabCounts();

                        return [
                            'openLeadsCount' => $counts['open'],
                            'unassignedCount' => $counts['unassigned'],
                            'assignedCount' => $counts['assigned'],
                            'closedLostCount' => $counts['closed_lost'],
                            'alreadyStudentsCount' => $counts['already_students'],
                            'duplicatesCount' => $counts['duplicates'],
                        ];
                    }),
                View::make('filament.pages.partials.leads-assigned-caller-bar')
                    ->visible(fn (): bool => $this->activeTab === 'assigned')
                    ->viewData(function (): array {
                        $selected = $this->tableFilters['meeting_with_user_id']['value'] ?? null;

                        return [
                            'totalAssigned' => $this->tabCounts()['assigned'],
                            'callers' => $this->assignedCallersBreakdown(),
                            'selectedCallerId' => filled($selected) ? (int) $selected : null,
                        ];
                    }),
                EmbeddedTable::make()
                    ->visible(fn (): bool => ! in_array($this->activeTab, ['already_students', 'duplicates'], true)),
                View::make('filament.pages.partials.leads-already-students')
                    ->visible(fn (): bool => $this->activeTab === 'already_students')
                    ->viewData(fn (): array => $this->alreadyStudentsViewData()),
                View::make('filament.pages.partials.leads-duplicates')
                    ->visible(fn (): bool => $this->activeTab === 'duplicates')
                    ->viewData(fn (): array => $this->duplicatesViewData()),
                RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_AFTER),
            ]);
    }

    public function getTabs(): array
    {
        $counts = $this->tabCounts();

        return [
            'all' => Tab::make('All Leads')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->openPipelineLeads())
                ->badge($counts['open'] + $counts['already_students']),
            'central_team' => Tab::make('Central Team')
                ->icon(Heroicon::OutlinedUserGroup)
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->openPipelineLeads()->where(function (Builder $inner): void {
                    $inner->where('lead_source', LeadSource::LeadSquared->value)
                        ->orWhereNotNull('leadsquared_prospect_id');
                }))
                ->badge($counts['central_team'])
                ->badgeColor('primary'),
            'unassigned' => Tab::make('Unassigned')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->openPipelineLeads()->whereNull('calling_assigned_at'))
                ->badge($counts['unassigned'])
                ->badgeColor('warning'),
            'assigned' => Tab::make('Assigned')
                ->icon(Heroicon::OutlinedPhoneArrowUpRight)
                ->modifyQueryUsing(fn (Builder $query): Builder => $query
                    ->openPipelineLeads()
                    ->whereNotNull('calling_assigned_at')
                    ->whereNotNull('meeting_with_user_id'))
                ->badge($counts['assigned'])
                ->badgeColor('info'),
            'direct' => Tab::make('Website & Walk-in')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->openPipelineLeads()->whereIn('lead_source', [
                    LeadSource::Website->value,
                    LeadSource::WalkIn->value,
                    LeadSource::WhatsApp->value,
                    LeadSource::WhatsAppAd->value,
                ]))
                ->badge($counts['direct']),
            'closed_lost' => Tab::make('Closed / Lost')
                ->icon(Heroicon::OutlinedNoSymbol)
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->closedLostLeads())
                ->badge($counts['closed_lost'])
                ->badgeColor('danger'),
            'already_students' => Tab::make('Already Students')
                ->icon(Heroicon::OutlinedAcademicCap)
                ->badge($counts['already_students'])
                ->badgeColor('success'),
            'duplicates' => Tab::make('Duplicates / Repeat')
                ->icon(Heroicon::OutlinedDocumentDuplicate)
                ->badge($counts['duplicates'])
                ->badgeColor('info'),
        ];
    }

    /**
     * @return array{open: int, closed_lost: int, already_students: int, central_team: int, unassigned: int, assigned: int, direct: int, duplicates: int}
     */
    protected function tabCounts(): array
    {
        return Cache::remember(
            self::TAB_COUNTS_CACHE_KEY,
            self::TAB_COUNTS_CACHE_SECONDS,
            fn (): array => [
                'open' => Enquiry::query()->openPipelineLeads()->count(),
                'closed_lost' => Enquiry::query()->closedLostLeads()->count(),
                'already_students' => $this->alreadyStudentsBaseQuery()->count(),
                'central_team' => Enquiry::query()
                    ->openPipelineLeads()
                    ->where(function (Builder $inner): void {
                        $inner->where('lead_source', LeadSource::LeadSquared->value)
                            ->orWhereNotNull('leadsquared_prospect_id');
                    })
                    ->count(),
                'unassigned' => Enquiry::query()->openPipelineLeads()->whereNull('calling_assigned_at')->count(),
                'assigned' => Enquiry::query()
                    ->openPipelineLeads()
                    ->whereNotNull('calling_assigned_at')
                    ->whereNotNull('meeting_with_user_id')
                    ->count(),
                'direct' => Enquiry::query()
                    ->openPipelineLeads()
                    ->whereIn('lead_source', [
                        LeadSource::Website->value,
                        LeadSource::WalkIn->value,
                        LeadSource::WhatsApp->value,
                        LeadSource::WhatsAppAd->value,
                    ])
                    ->count(),
                'duplicates' => $this->countDuplicatesAndRepeats(),
            ],
        );
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('assignFilteredForCalling')
                ->label('Assign this filter')
                ->icon(Heroicon::OutlinedPhoneArrowUpRight)
                ->visible(fn (): bool => CrmAccess::can(Auth::user(), CrmPermission::LeadsReassign)
                    && ! in_array($this->activeTab, ['assigned', 'already_students', 'duplicates', 'closed_lost'], true))
                ->form([
                    Select::make('staff_user_ids')
                        ->label('Caller(s)')
                        ->helperText('Pick 1 caller to assign all, or pick multiple callers to split evenly (Round-Robin).')
                        ->options(fn (): array => LeadAssignmentService::activeStaffOptionsWithLoad())
                        ->multiple()
                        ->searchable()
                        ->required()
                        ->native(false),
                    TextInput::make('limit_per_staff')
                        ->label('Max leads per caller (optional)')
                        ->numeric()
                        ->minValue(1)
                        ->maxValue(2000)
                        ->placeholder('Leave blank to assign all matching unassigned leads')
                        ->helperText('Example: pick 3 callers + enter 50 = 50 leads each (150 total).'),
                ])
                ->modalHeading('Assign & distribute leads')
                ->modalDescription('Unassigned leads in the current tab/filter are distributed evenly across the selected caller(s) in round-robin order.')
                ->action(function (array $data): void {
                    $filters = $this->tableFilters ?? [];
                    $limitPerStaff = filled($data['limit_per_staff'] ?? null)
                        ? max(1, (int) $data['limit_per_staff'])
                        : null;

                    $hasNarrowFilter = $limitPerStaff !== null
                        || filled($filters['lead_school_tag_id']['value'] ?? null)
                        || filled($filters['lead_class_tag_id']['value'] ?? null)
                        || filled($filters['lead_source']['value'] ?? null)
                        || filled($filters['central_team_stream']['value'] ?? null)
                        || filled($filters['city']['value'] ?? null)
                        || filled($filters['central_team_sub_source']['value'] ?? null)
                        || in_array($this->activeTab, ['central_team', 'direct', 'unassigned'], true);

                    if (! $hasNarrowFilter) {
                        Notification::make()
                            ->title('Choose a tab, filter, or per-caller cap first')
                            ->body('Pick a tab (like Central Team or Unassigned), apply a filter, or set a max leads per caller cap before bulk assigning.')
                            ->warning()
                            ->send();

                        return;
                    }

                    $staffIds = collect($data['staff_user_ids'] ?? [])
                        ->map(fn ($id): int => (int) $id)
                        ->filter()
                        ->unique()
                        ->values()
                        ->all();

                    $staffMembers = User::query()
                        ->whereIn('id', $staffIds)
                        ->where('is_active', true)
                        ->orderBy('name')
                        ->get()
                        ->all();

                    $assignedBy = Auth::user();

                    if (! $assignedBy instanceof User || $staffMembers === []) {
                        return;
                    }

                    $query = $this->getFilteredTableQuery();

                    if ($query === null) {
                        return;
                    }

                    $maxTotal = $limitPerStaff !== null ? $limitPerStaff * count($staffMembers) : null;

                    $leadsQuery = (clone $query)
                        ->openPipelineLeads()
                        ->whereNull('calling_assigned_at')
                        ->reorder()
                        ->orderByRaw('COALESCE(enquiries.leadsquared_modified_at, enquiries.created_at) DESC')
                        ->orderByDesc('enquiries.id');

                    if ($maxTotal !== null) {
                        $leadsQuery->limit($maxTotal);
                    }

                    $leadIds = $leadsQuery->pluck('enquiries.id')->all();

                    $enquiries = \Illuminate\Support\LazyCollection::make(function () use ($leadIds): \Generator {
                        foreach (array_chunk($leadIds, 500) as $idChunk) {
                            $rows = \App\Models\Enquiry::query()
                                ->whereIn('id', $idChunk)
                                ->get()
                                ->keyBy('id');

                            foreach ($idChunk as $id) {
                                if ($rows->has($id)) {
                                    yield $rows->get($id);
                                }
                            }
                        }
                    });

                    $result = app(LeadAssignmentService::class)->distributeRoundRobin(
                        $enquiries,
                        $staffMembers,
                        $assignedBy,
                        'Assigned from the filtered leads list.',
                        limitPerStaff: $limitPerStaff,
                    );

                    $count = $result['total'];

                    if ($count > 0) {
                        self::flushTabCountsCache();
                    }

                    $breakdown = collect($result['per_staff'])
                        ->map(fn (array $entry): string => $entry['user']->name.' ('.$entry['count'].')')
                        ->implode(', ');

                    Notification::make()
                        ->title($count > 0 ? 'Leads distributed' : 'Nothing new to assign')
                        ->body($count > 0
                            ? number_format($count).' lead(s) assigned: '.$breakdown.'.'
                            : 'Every matching open lead in this filter is already assigned.')
                        ->success()
                        ->send();
                }),
            Action::make('deleteTheseLeads')
                ->label('Delete these leads')
                ->icon(Heroicon::OutlinedTrash)
                ->color('danger')
                ->visible(fn (): bool => app(UncalledExcelLeadDeleteService::class)->isSuperAdmin(Auth::user())
                    && ! in_array($this->activeTab, ['already_students', 'duplicates'], true))
                ->requiresConfirmation()
                ->modalHeading('Delete these leads')
                ->modalDescription(function (): string {
                    $preview = app(UncalledExcelLeadDeleteService::class)->previewLeadQuery($this->getFilteredTableQuery());

                    return $preview['removable'].' leads in this list will be removed. Website, Excel, and office leads are included. '
                        .$preview['kept'].' will stay because the child has joined, fees are saved, or attendance is saved.';
                })
                ->modalSubmitActionLabel('Delete these leads')
                ->action(function (): void {
                    $actor = Auth::user();
                    $query = $this->getFilteredTableQuery();

                    if (! $actor instanceof User || $query === null) {
                        return;
                    }

                    $removed = 0;
                    $kept = 0;

                    (clone $query)
                        ->reorder()
                        ->select('enquiries.id')
                        ->chunkById(500, function ($chunk) use ($actor, &$removed, &$kept): void {
                            $chunkResult = app(UncalledExcelLeadDeleteService::class)->deleteLeadIds(
                                $actor,
                                $chunk->pluck('id')->all(),
                                'All leads list',
                            );
                            $removed += $chunkResult['removed'];
                            $kept += $chunkResult['kept'];
                        }, 'enquiries.id', 'id');

                    $result = ['removed' => $removed, 'kept' => $kept];

                    if ($result['removed'] > 0) {
                        self::flushTabCountsCache();
                    }

                    $notice = app(UncalledExcelLeadDeleteService::class)->leadResultNotice($result['removed'], $result['kept']);

                    $notification = Notification::make()
                        ->title($notice['title'])
                        ->body($notice['body']);

                    ($notice['warning'] ? $notification->warning() : $notification->success())->send();
                }),
            Action::make('newLead')
                ->label('New Lead')
                ->icon(Heroicon::OutlinedMagnifyingGlass)
                ->url(StudentSearchPage::getUrl()),
        ];
    }

    /**
     * System-created student enrollment sources that are NOT real leads (Bulk Student Import & Direct Admission).
     *
     * @return list<string>
     */
    protected function systemEnrollmentLeadSources(): array
    {
        return [
            LeadSource::BulkImport->value,
            LeadSource::DirectAdmission->value,
        ];
    }

    /**
     * Enrolled students who actually arrived via a real lead channel (Central Team sync,
     * Website, Walk-in, Bulk upload leads / school sheet, WhatsApp, or manual lead entry).
     * Explicitly EXCLUDES normal students added via Bulk Student Import or Direct Admission
     * unless they also matched a real lead / Central Team sync.
     *
     * @return Builder<Student>
     */
    protected function alreadyStudentsBaseQuery(): Builder
    {
        $excluded = $this->systemEnrollmentLeadSources();

        return Student::query()
            ->where(function (Builder $studentStage): void {
                $studentStage->whereIn('status', [
                    StudentStatus::Enrolled->value,
                    StudentStatus::Completed->value,
                    StudentStatus::Dropped->value,
                    StudentStatus::Approved->value,
                    StudentStatus::AdmissionSubmitted->value,
                    StudentStatus::VerificationPending->value,
                ])->orWhereHas('activeEnrollment');
            })
            ->where(function (Builder $matched) use ($excluded): void {
                $matched->whereHas('visits', fn (Builder $v): Builder => $v->where('remarks', 'like', Visit::LEADSQUARED_SYNC_REMARKS_PREFIX.'%'))
                    ->orWhere('custom_data', 'like', '%"central_team"%')
                    ->orWhereHas('enquiries', fn (Builder $e): Builder => $e->whereNotIn('lead_source', $excluded))
                    ->orWhereHas('enquiries', fn (Builder $e): Builder => $e->whereNotNull('leadsquared_prospect_id'));
            });
    }

    /**
     * @return array<string, mixed>
     */
    protected function alreadyStudentsViewData(): array
    {
        $perPage = CrmPagination::LEADS_PER_PAGE;
        $query = $this->alreadyStudentsBaseQuery()
            ->with([
                'activeEnrollment.course',
                'activeBatchStudent.batch',
                'enquiries' => fn ($q) => $q->latest('id'),
                'visits' => fn ($q) => $q->where('remarks', 'like', Visit::LEADSQUARED_SYNC_REMARKS_PREFIX.'%')->latest('id'),
            ]);

        $excluded = $this->systemEnrollmentLeadSources();

        if ($this->alreadyStudentsSource === 'central_team') {
            $query->where(function (Builder $ct): void {
                $ct->whereHas('visits', fn (Builder $v): Builder => $v->where('remarks', 'like', Visit::LEADSQUARED_SYNC_REMARKS_PREFIX.'%'))
                    ->orWhere('custom_data', 'like', '%"central_team"%')
                    ->orWhereHas('enquiries', fn (Builder $e): Builder => $e->where('lead_source', LeadSource::LeadSquared->value)->orWhereNotNull('leadsquared_prospect_id'));
            });
        } elseif ($this->alreadyStudentsSource === 'other') {
            $query->whereHas('enquiries', fn (Builder $e): Builder => $e->whereNotIn('lead_source', array_merge([LeadSource::LeadSquared->value], $excluded)));
        }

        if (filled($this->alreadyStudentsSearch)) {
            $term = '%'.addcslashes(trim($this->alreadyStudentsSearch), '%_\\').'%';
            $digits = preg_replace('/\D+/', '', $this->alreadyStudentsSearch) ?? '';

            $query->where(function (Builder $inner) use ($term, $digits): void {
                $inner->where('name', 'like', $term)
                    ->orWhere('city', 'like', $term)
                    ->orWhereHas('activeEnrollment', fn (Builder $e): Builder => $e->where('enrollment_number', 'like', $term));

                if (strlen($digits) >= 4) {
                    $inner->orWhere('mobile', 'like', '%'.$digits.'%')
                        ->orWhere('alternate_mobile', 'like', '%'.$digits.'%');
                }
            });
        }

        $total = (clone $query)->count();
        $maxPage = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $this->alreadyStudentsPage), $maxPage);

        $students = $query
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->forPage($page, $perPage)
            ->get();

        $rows = $students->map(function (Student $student): array {
            $enrollment = $student->activeEnrollment;
            $batch = $student->activeBatchStudent?->batch;
            $ctMeta = is_array($student->custom_data['central_team'] ?? null)
                ? $student->custom_data['central_team']
                : [];
            $hasCtVisit = $student->visits->isNotEmpty();

            $sources = [];
            foreach ($student->enquiries as $enq) {
                if ($enq->lead_source?->isSystemEnrollment()) {
                    if (filled($enq->leadsquared_prospect_id) && ! in_array('Central Team', $sources, true)) {
                        $sources[] = 'Central Team';
                    }

                    continue;
                }

                $label = $enq->lead_source?->label();
                if ($label && ! in_array($label, $sources, true)) {
                    $sources[] = $label;
                }
                if (filled($enq->leadsquared_prospect_id) && ! in_array('Central Team', $sources, true)) {
                    $sources[] = 'Central Team';
                }
            }
            if (($hasCtVisit || $ctMeta !== []) && ! in_array('Central Team', $sources, true)) {
                array_unshift($sources, 'Central Team');
            }

            $subSource = trim((string) ($ctMeta['contact_source'] ?? $ctMeta['utm_source'] ?? $ctMeta['source_campaign'] ?? ''));
            $matchedAt = null;
            if (filled($ctMeta['modified_on'] ?? null)) {
                $matchedAt = (string) $ctMeta['modified_on'];
            } elseif (filled($ctMeta['matched_at'] ?? null)) {
                $matchedAt = Carbon::parse($ctMeta['matched_at'])->format('d M Y, h:i A');
            } elseif ($student->visits->first()) {
                $matchedAt = $student->visits->first()->created_at?->format('d M Y, h:i A');
            } elseif ($student->enquiries->first()) {
                $matchedAt = $student->enquiries->first()->created_at?->format('d M Y, h:i A');
            }

            $statusEnum = $student->status ?? StudentStatus::Enrolled;
            $statusLabel = match ($statusEnum) {
                StudentStatus::Enrolled => 'Already Enrolled',
                StudentStatus::Completed => 'Completed Student',
                StudentStatus::Dropped => 'Dropped Student',
                StudentStatus::Approved => 'Admission Approved',
                StudentStatus::AdmissionSubmitted => 'Admission Submitted',
                StudentStatus::VerificationPending => 'Verification Pending',
                default => $statusEnum->label(),
            };
            $statusTone = match ($statusEnum) {
                StudentStatus::Enrolled => 'emerald',
                StudentStatus::Dropped => 'rose',
                default => 'sky',
            };

            return [
                'student_id' => $student->id,
                'roll_no' => $enrollment?->enrollment_number ?: ('STU-'.$student->id),
                'name' => $student->name,
                'mobile' => $student->mobile,
                'city' => $student->city ?: ($ctMeta['city'] ?? null),
                'course' => $enrollment?->course?->name ?: $statusEnum->label(),
                'batch' => $batch?->name,
                'status_label' => $statusLabel,
                'status_tone' => $statusTone,
                'sources' => $sources === [] ? ['Enquiry'] : $sources,
                'sub_source' => $subSource !== '' ? $subSource : null,
                'matched_at_label' => $matchedAt,
            ];
        });

        $from = $total > 0 ? (($page - 1) * $perPage) + 1 : 0;
        $to = min($total, $page * $perPage);

        return [
            'rows' => $rows,
            'total' => $total,
            'page' => $page,
            'perPage' => $perPage,
            'from' => $from,
            'to' => $to,
            'alreadyStudentsSource' => $this->alreadyStudentsSource,
        ];
    }

    protected function countDuplicatesAndRepeats(): int
    {
        return $this->collectDuplicateRows('all', '')->count();
    }

    /**
     * @return array<string, mixed>
     */
    protected function duplicatesViewData(): array
    {
        $perPage = CrmPagination::LEADS_PER_PAGE;
        $allRows = $this->collectDuplicateRows($this->duplicatesKind, $this->duplicatesSearch);
        $total = $allRows->count();
        $maxPage = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $this->duplicatesPage), $maxPage);

        $rows = $allRows->slice(($page - 1) * $perPage, $perPage)->values();
        $from = $total > 0 ? (($page - 1) * $perPage) + 1 : 0;
        $to = min($total, $page * $perPage);

        return [
            'rows' => $rows,
            'total' => $total,
            'page' => $page,
            'perPage' => $perPage,
            'from' => $from,
            'to' => $to,
            'duplicatesKind' => $this->duplicatesKind,
        ];
    }

    /**
     * Collect all multi-source overlaps, duplicate-mobile matches, and repeat enquiries across the CRM.
     *
     * @return Collection<int, array<string, mixed>>
     */
    protected function collectDuplicateRows(string $kind, string $search): Collection
    {
        $items = [];
        $excluded = $this->systemEnrollmentLeadSources();

        // 1. CRM + Central Team overlaps (existing real lead from Website/Walk-in/School List/etc. also matched on Central Team)
        // Excludes BulkImport & DirectAdmission system student enrollments (those belong in "Already Students")
        if ($kind === 'all' || $kind === 'overlap') {
            $overlaps = Enquiry::query()
                ->with(['student.activeEnrollment'])
                ->whereNotIn('lead_source', array_merge([LeadSource::LeadSquared->value], $excluded))
                ->whereNotNull('leadsquared_prospect_id')
                ->latest('updated_at')
                ->limit(300)
                ->get();

            foreach ($overlaps as $enquiry) {
                if (! $enquiry->student instanceof Student) {
                    continue;
                }

                $meta = is_array($enquiry->leadsquared_meta) ? $enquiry->leadsquared_meta : [];
                $sub = trim((string) ($meta['contact_source'] ?? $meta['utm_source'] ?? ''));

                $items[$enquiry->student_id] = [
                    'student_id' => $enquiry->student_id,
                    'ref_number' => $enquiry->enquiry_number,
                    'name' => $enquiry->student->name,
                    'mobile' => $enquiry->student->mobile,
                    'city' => $enquiry->student->city,
                    'is_enrolled' => $enquiry->student->status === StudentStatus::Enrolled || $enquiry->student->activeEnrollment !== null,
                    'reasons' => ['CRM + Central Team'],
                    'sources' => array_values(array_unique(array_filter([$enquiry->lead_source?->label(), 'Central Team']))),
                    'detail' => $sub !== '' ? $sub : ($meta['source_campaign'] ?? null),
                    'sort_ts' => ($enquiry->leadsquared_modified_at ?? $enquiry->updated_at ?? $enquiry->created_at)?->timestamp ?? 0,
                    'activity_label' => ($enquiry->leadsquared_modified_at ?? $enquiry->updated_at ?? $enquiry->created_at)?->format('d M Y, h:i A'),
                ];
            }
        }

        // 2. Duplicate mobile matches inside Central Team (duplicate_count > 0 or >1 prospect ID)
        if ($kind === 'all' || $kind === 'duplicate_mobile') {
            $dupMobiles = Enquiry::query()
                ->with(['student.activeEnrollment'])
                ->whereNotNull('leadsquared_meta')
                ->where(function (Builder $q): void {
                    $q->where('leadsquared_meta', 'like', '%"duplicate_count"%')
                        ->orWhere('leadsquared_meta', 'like', '%"duplicate_prospect_ids"%');
                })
                ->latest('updated_at')
                ->limit(300)
                ->get();

            foreach ($dupMobiles as $enquiry) {
                if (! $enquiry->student instanceof Student) {
                    continue;
                }
                $meta = is_array($enquiry->leadsquared_meta) ? $enquiry->leadsquared_meta : [];
                $dupCount = (int) ($meta['duplicate_count'] ?? 0);
                $dupIds = is_array($meta['duplicate_prospect_ids'] ?? null) ? $meta['duplicate_prospect_ids'] : [];
                if ($dupCount <= 0 && $dupIds === []) {
                    continue;
                }

                $times = max(2, $dupCount + 1, count($dupIds) + 1);
                $reason = "{$times}x Duplicate Mobile";
                $sid = $enquiry->student_id;

                if (isset($items[$sid])) {
                    $items[$sid]['reasons'][] = $reason;
                } else {
                    $sub = trim((string) ($meta['contact_source'] ?? $meta['utm_source'] ?? ''));
                    $items[$sid] = [
                        'student_id' => $sid,
                        'ref_number' => $enquiry->enquiry_number,
                        'name' => $enquiry->student->name,
                        'mobile' => $enquiry->student->mobile,
                        'city' => $enquiry->student->city,
                        'is_enrolled' => $enquiry->student->status === StudentStatus::Enrolled || $enquiry->student->activeEnrollment !== null,
                        'reasons' => [$reason],
                        'sources' => [$enquiry->lead_source?->label() ?? 'Central Team'],
                        'detail' => $sub !== '' ? $sub : 'Merged onto 1 lead',
                        'sort_ts' => ($enquiry->leadsquared_modified_at ?? $enquiry->updated_at ?? $enquiry->created_at)?->timestamp ?? 0,
                        'activity_label' => ($enquiry->leadsquared_modified_at ?? $enquiry->updated_at ?? $enquiry->created_at)?->format('d M Y, h:i A'),
                    ];
                }
            }
        }

        // 3. Repeat enquiries across real lead sources (students with >1 real lead enquiry, excluding system enrollments)
        if ($kind === 'all' || $kind === 'repeat') {
            $repeatStudentIds = Enquiry::query()
                ->whereNotIn('lead_source', $excluded)
                ->select('student_id', DB::raw('COUNT(*) as enq_count'))
                ->groupBy('student_id')
                ->havingRaw('COUNT(*) > 1')
                ->limit(300)
                ->pluck('enq_count', 'student_id');

            if ($repeatStudentIds->isNotEmpty()) {
                $students = Student::query()
                    ->with([
                        'activeEnrollment',
                        'enquiries' => fn ($q) => $q->whereNotIn('lead_source', $excluded)->latest('id'),
                    ])
                    ->whereIn('id', $repeatStudentIds->keys()->all())
                    ->get();

                foreach ($students as $student) {
                    $count = (int) ($repeatStudentIds[$student->id] ?? $student->enquiries->count());
                    $latest = $student->enquiries->first();
                    $sources = $student->enquiries
                        ->map(fn (Enquiry $e): ?string => $e->lead_source?->label())
                        ->filter()
                        ->unique()
                        ->values()
                        ->all();
                    $reason = "{$count} Enquiries";

                    if (isset($items[$student->id])) {
                        $items[$student->id]['reasons'][] = $reason;
                        $items[$student->id]['sources'] = array_values(array_unique(array_merge($items[$student->id]['sources'], $sources)));
                    } else {
                        $items[$student->id] = [
                            'student_id' => $student->id,
                            'ref_number' => $latest?->enquiry_number ?: ('STU-'.$student->id),
                            'name' => $student->name,
                            'mobile' => $student->mobile,
                            'city' => $student->city,
                            'is_enrolled' => $student->status === StudentStatus::Enrolled || $student->activeEnrollment !== null,
                            'reasons' => [$reason],
                            'sources' => $sources === [] ? ['Enquiry'] : $sources,
                            'detail' => null,
                            'sort_ts' => ($latest?->leadsquared_modified_at ?? $latest?->created_at)?->timestamp ?? 0,
                            'activity_label' => ($latest?->leadsquared_modified_at ?? $latest?->created_at)?->format('d M Y, h:i A'),
                        ];
                    }
                }
            }
        }

        $collection = collect(array_values($items))
            ->map(function (array $row): array {
                $row['reasons'] = array_values(array_unique($row['reasons']));

                return $row;
            })
            ->sortByDesc('sort_ts')
            ->values();

        if (filled($search)) {
            $needle = mb_strtolower(trim($search));
            $digits = preg_replace('/\D+/', '', $search) ?? '';

            $collection = $collection->filter(function (array $row) use ($needle, $digits): bool {
                $haystack = mb_strtolower(implode(' ', [
                    $row['name'] ?? '',
                    $row['ref_number'] ?? '',
                    $row['city'] ?? '',
                    $row['detail'] ?? '',
                    implode(' ', $row['sources'] ?? []),
                    implode(' ', $row['reasons'] ?? []),
                ]));

                if (str_contains($haystack, $needle)) {
                    return true;
                }

                return strlen($digits) >= 4 && str_contains((string) ($row['mobile'] ?? ''), $digits);
            })->values();
        }

        return $collection;
    }
}
