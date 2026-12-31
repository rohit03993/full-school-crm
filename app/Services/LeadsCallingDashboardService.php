<?php

namespace App\Services;

use App\Enums\CallStatus;
use App\Enums\LeadSource;
use App\Enums\LostReason;
use App\Enums\VisitStatus;
use App\Filament\Pages\StudentProfilePage;
use App\Models\Enquiry;
use App\Models\Student;
use App\Models\StudentCall;
use App\Models\User;
use App\Models\Visit;
use App\Support\CrmCacheInvalidator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class LeadsCallingDashboardService
{
    public const DEFAULT_UNTOUCHED_HOURS = 24;

    public const DEFAULT_OVERDUE_HOURS = 48;

    protected const CACHE_SECONDS = 60;

    protected const CACHE_VERSION_KEY = 'crm.leads_calling_dashboard.cache_version';

    public static function flushCache(): void
    {
        Cache::increment(self::CACHE_VERSION_KEY);
    }

    protected function cacheKey(string $section, ?Carbon $from, ?Carbon $to, ?string $extra = null): string
    {
        $version = (int) Cache::get(self::CACHE_VERSION_KEY, 1);

        return implode(':', [
            'crm.leads_calling_dashboard',
            'v'.$version,
            $section,
            $from?->toDateTimeString() ?? 'all',
            $to?->toDateTimeString() ?? 'all',
            $extra ?? 'all',
        ]);
    }

    public function __construct(
        protected LeadAssignmentService $assignments,
        protected AuditService $audit,
    ) {}

    /**
     * Resolve preset or custom date bounds.
     *
     * @return array{from: ?Carbon, to: ?Carbon, label: string}
     */
    public function resolveDateRange(string $preset, ?string $customFrom = null, ?string $customTo = null): array
    {
        return match ($preset) {
            'today' => [
                'from' => today()->startOfDay(),
                'to' => today()->endOfDay(),
                'label' => 'Today ('.today()->format('d M Y').')',
            ],
            'yesterday' => [
                'from' => today()->subDay()->startOfDay(),
                'to' => today()->subDay()->endOfDay(),
                'label' => 'Yesterday ('.today()->subDay()->format('d M Y').')',
            ],
            '7d' => [
                'from' => today()->subDays(6)->startOfDay(),
                'to' => today()->endOfDay(),
                'label' => 'Last 7 days',
            ],
            '30d' => [
                'from' => today()->subDays(29)->startOfDay(),
                'to' => today()->endOfDay(),
                'label' => 'Last 30 days',
            ],
            'month' => [
                'from' => today()->startOfMonth()->startOfDay(),
                'to' => today()->endOfDay(),
                'label' => today()->format('F Y'),
            ],
            'custom' => (function () use ($customFrom, $customTo): array {
                $from = filled($customFrom) ? Carbon::parse($customFrom)->startOfDay() : today()->subDays(29)->startOfDay();
                $to = filled($customTo) ? Carbon::parse($customTo)->endOfDay() : today()->endOfDay();

                if ($from->greaterThan($to)) {
                    [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
                }

                return [
                    'from' => $from,
                    'to' => $to,
                    'label' => $from->format('d M Y').' – '.$to->format('d M Y'),
                ];
            })(),
            default => [
                'from' => null,
                'to' => null,
                'label' => 'All time',
            ],
        };
    }

    /**
     * Marketing -> Calling -> Campus Visit -> Admission conversion funnel.
     *
     * @return array{
     *     total_leads: int,
     *     unassigned: int,
     *     not_called: int,
     *     contacted: int,
     *     contacted_pct: int,
     *     connected: int,
     *     connect_rate_pct: int,
     *     in_progress: int,
     *     visit_booked: int,
     *     campus_visited: int,
     *     visit_showup_pct: int,
     *     converted: int,
     *     conversion_pct: int,
     *     closed_lost: int
     * }
     */
    public function funnel(?Carbon $from, ?Carbon $to, ?string $sourceFilter = null, ?int $importId = null): array
    {
        return Cache::remember(
            $this->cacheKey('funnel', $from, $to, ($sourceFilter ?? 'all').'.import.'.($importId ?? 'all')),
            self::CACHE_SECONDS,
            function () use ($from, $to, $sourceFilter, $importId): array {
                $base = $this->cohortQuery($from, $to, $sourceFilter, $importId);

                $totalLeads = (clone $base)->count();
                $unassigned = (clone $base)->openPipelineLeads()->whereNull('calling_assigned_at')->count();
                $notCalled = (clone $base)->whereDoesntHave('student.calls', function (Builder $c): void {
                    $c->whereNull('call_purpose')
                        ->whereNull('student_case_id');
                })->count();
                $contacted = max(0, $totalLeads - $notCalled);

                $connected = (clone $base)->whereHas('student.calls', function (Builder $c): void {
                    $c->where('call_status', CallStatus::Connected)
                        ->whereNull('call_purpose')
                        ->whereNull('student_case_id');
                })->count();

                $inProgress = (clone $base)
                    ->openPipelineLeads()
                    ->whereIn('latest_visit_status', [
                        VisitStatus::Interested->value,
                        VisitStatus::FollowUpRequired->value,
                        VisitStatus::AdmissionReady->value,
                    ])
                    ->count();

                $visitBooked = (clone $base)
                    ->openPipelineLeads()
                    ->where('latest_visit_status', VisitStatus::VisitScheduled->value)
                    ->count();

                $campusVisited = (clone $base)
                    ->whereHas('student.visits', fn (Builder $v) => $v->realCampusVisits())
                    ->count();

                $converted = (clone $base)
                    ->where(function (Builder $conv): void {
                        $conv->where('latest_visit_status', VisitStatus::Joined->value)
                            ->orWhereHas('student.activeEnrollment');
                    })
                    ->count();

                $closedLost = (clone $base)->closedLostLeads()->count();

                return [
                    'total_leads' => $totalLeads,
                    'unassigned' => $unassigned,
                    'not_called' => $notCalled,
                    'contacted' => $contacted,
                    'contacted_pct' => $totalLeads > 0 ? (int) round(($contacted / $totalLeads) * 100) : 0,
                    'connected' => $connected,
                    'connect_rate_pct' => $contacted > 0 ? (int) round(($connected / $contacted) * 100) : 0,
                    'in_progress' => $inProgress,
                    'visit_booked' => $visitBooked,
                    'campus_visited' => $campusVisited,
                    'visit_showup_pct' => ($visitBooked + $campusVisited) > 0
                        ? (int) round(($campusVisited / max(1, $visitBooked + $campusVisited)) * 100)
                        : 0,
                    'converted' => $converted,
                    'conversion_pct' => $totalLeads > 0 ? (int) round(($converted / $totalLeads) * 100) : 0,
                    'closed_lost' => $closedLost,
                ];
            },
        );
    }

    /**
     * Marketing channel / source ROI table (Leads -> Connected -> Visits -> Converted -> Conv %).
     * Uses grouped queries + 60s caching so large lead tables stay fast.
     *
     * @return list<array{
     *     source: string,
     *     label: string,
     *     leads: int,
     *     contacted: int,
     *     connected: int,
     *     connect_rate: int,
     *     visit_booked: int,
     *     campus_visited: int,
     *     converted: int,
     *     conversion_rate: int,
     *     closed_lost: int
     * }>
     */
    public function sourceBreakdown(?Carbon $from, ?Carbon $to, ?int $importId = null): array
    {
        return Cache::remember(
            $this->cacheKey('source_breakdown', $from, $to, 'import.'.($importId ?? 'all')),
            self::CACHE_SECONDS,
            function () use ($from, $to, $importId): array {
                $base = $this->cohortQuery($from, $to, null, $importId);

                $groupCounts = static fn (Builder $query): array => $query
                    ->select('lead_source')
                    ->selectRaw('COUNT(*) as cnt')
                    ->groupBy('lead_source')
                    ->toBase()
                    ->pluck('cnt', 'lead_source')
                    ->mapWithKeys(fn ($cnt, $key): array => [(string) $key => (int) $cnt])
                    ->all();

                $totals = $groupCounts(clone $base);

                if ($totals === []) {
                    return [];
                }

                $notCalled = $groupCounts((clone $base)->whereDoesntHave('student.calls', function (Builder $c): void {
                    $c->whereNull('call_purpose')
                        ->whereNull('student_case_id');
                }));
                $connected = $groupCounts((clone $base)->whereHas('student.calls', function (Builder $c): void {
                    $c->where('call_status', CallStatus::Connected)
                        ->whereNull('call_purpose')
                        ->whereNull('student_case_id');
                }));
                $visitBooked = $groupCounts((clone $base)->openPipelineLeads()->where('latest_visit_status', VisitStatus::VisitScheduled->value));
                $campusVisited = $groupCounts((clone $base)->whereHas('student.visits', fn (Builder $v) => $v->realCampusVisits()));
                $converted = $groupCounts((clone $base)->where(function (Builder $conv): void {
                    $conv->where('latest_visit_status', VisitStatus::Joined->value)
                        ->orWhereHas('student.activeEnrollment');
                }));
                $closedLost = $groupCounts((clone $base)->closedLostLeads());

                $rows = [];

                foreach ($totals as $sourceVal => $totalLeads) {
                    if ($sourceVal === '' || $totalLeads <= 0) {
                        continue;
                    }

                    $label = LeadSource::tryFrom($sourceVal)?->label() ?? ucfirst($sourceVal);
                    $sourceContacted = max(0, $totalLeads - (int) ($notCalled[$sourceVal] ?? 0));
                    $sourceConnected = (int) ($connected[$sourceVal] ?? 0);
                    $sourceConverted = (int) ($converted[$sourceVal] ?? 0);

                    $rows[] = [
                        'source' => $sourceVal,
                        'label' => $label,
                        'leads' => $totalLeads,
                        'contacted' => $sourceContacted,
                        'connected' => $sourceConnected,
                        'connect_rate' => $sourceContacted > 0 ? (int) round(($sourceConnected / $sourceContacted) * 100) : 0,
                        'visit_booked' => (int) ($visitBooked[$sourceVal] ?? 0),
                        'campus_visited' => (int) ($campusVisited[$sourceVal] ?? 0),
                        'converted' => $sourceConverted,
                        'conversion_rate' => (int) round(($sourceConverted / $totalLeads) * 100),
                        'closed_lost' => (int) ($closedLost[$sourceVal] ?? 0),
                    ];
                }

                usort($rows, function (array $a, array $b): int {
                    if ($a['converted'] !== $b['converted']) {
                        return $b['converted'] <=> $a['converted'];
                    }

                    return $b['leads'] <=> $a['leads'];
                });

                return $rows;
            },
        );
    }

    /**
     * Live list of leads with a booked campus visit (Visit Scheduled).
     *
     * @return array{total: int, rows: list<array<string, mixed>>}
     */
    public function visitBookedLeads(?string $search = null, int $limit = 40): array
    {
        $query = Enquiry::query()
            ->openPipelineLeads()
            ->where('latest_visit_status', VisitStatus::VisitScheduled->value)
            ->with(['student', 'course', 'classTag', 'meetingWith']);

        $this->applyStudentSearch($query, $search);

        $total = (clone $query)->count();
        $rows = $query
            ->leftJoin('students as s_sort', 's_sort.id', '=', 'enquiries.student_id')
            ->orderByRaw('CASE WHEN s_sort.next_call_followup_at IS NULL THEN 1 ELSE 0 END ASC')
            ->orderBy('s_sort.next_call_followup_at')
            ->select('enquiries.*')
            ->limit($limit)
            ->get()
            ->map(function (Enquiry $enquiry): array {
                $student = $enquiry->student;

                return [
                    'enquiry_id' => $enquiry->id,
                    'student_id' => $enquiry->student_id,
                    'enquiry_number' => $enquiry->enquiry_number,
                    'name' => $student?->name ?? 'Lead',
                    'mobile' => $student?->mobile,
                    'course' => $enquiry->leadClassLabel(),
                    'source' => $enquiry->lead_source?->label() ?? '—',
                    'caller' => $enquiry->meetingWith?->name ?? 'Unassigned',
                    'scheduled_at' => $student?->next_call_followup_at?->format('d M Y, h:i A') ?? 'Not set',
                    'is_overdue' => $student?->next_call_followup_at?->isPast() ?? false,
                    'last_notes' => $student?->last_call_notes,
                    'profile_url' => $student ? StudentProfilePage::getUrl(['record' => $student->id]) : '#',
                ];
            })
            ->all();

        return ['total' => $total, 'rows' => $rows];
    }

    /**
     * Live list of converted (enrolled) students who arrived via real lead channels.
     *
     * @return array{total: int, rows: list<array<string, mixed>>}
     */
    public function convertedLeads(?Carbon $from, ?Carbon $to, ?string $search = null, int $limit = 40): array
    {
        $query = Enquiry::query()
            ->where(function (Builder $realLead): void {
                $realLead->whereNotIn('lead_source', [
                    LeadSource::BulkImport->value,
                    LeadSource::DirectAdmission->value,
                ])->orWhereNotNull('leadsquared_prospect_id');
            })
            ->where(function (Builder $converted) use ($from, $to): void {
                $converted->whereHas('student.activeEnrollment', function (Builder $enr) use ($from, $to): void {
                    if ($from && $to) {
                        $enr->whereBetween('enrolled_at', [$from, $to]);
                    }
                })->orWhere(function (Builder $joined) use ($from, $to): void {
                    $joined->where('latest_visit_status', VisitStatus::Joined->value);
                    if ($from && $to) {
                        $joined->whereBetween('updated_at', [$from, $to]);
                    }
                });
            })
            ->with(['student.activeEnrollment.course', 'student.activeBatchStudent.batch', 'course', 'meetingWith']);

        $this->applyStudentSearch($query, $search);

        $total = (clone $query)->distinct('student_id')->count('student_id');
        $rows = $query
            ->orderByDesc('updated_at')
            ->limit($limit * 2)
            ->get()
            ->unique('student_id')
            ->take($limit)
            ->map(function (Enquiry $enquiry): array {
                $student = $enquiry->student;
                $enr = $student?->activeEnrollment;

                return [
                    'student_id' => $enquiry->student_id,
                    'name' => $student?->name ?? 'Student',
                    'mobile' => $student?->mobile,
                    'enrollment_number' => $enr?->enrollment_number ?? 'Joined',
                    'course' => $enr?->course?->name ?? $enquiry->course?->name ?? '—',
                    'batch' => $student?->activeBatchStudent?->batch?->name,
                    'source' => $enquiry->lead_source?->label() ?? '—',
                    'caller' => $enquiry->meetingWith?->name ?? 'Direct / Unassigned',
                    'enrolled_at' => ($enr?->enrolled_at ?? $enquiry->updated_at)?->format('d M Y'),
                    'profile_url' => $student ? StudentProfilePage::getUrl(['record' => $student->id]) : '#',
                ];
            })
            ->values()
            ->all();

        return ['total' => $total, 'rows' => $rows];
    }

    /**
     * SLA Aging summary: assigned leads untouched > N hours or overdue > M hours,
     * grouped both overall and per caller so managers can reclaim stuck leads in 1 click.
     *
     * @return array{
     *     untouched_hours: int,
     *     overdue_hours: int,
     *     untouched_total: int,
     *     overdue_total: int,
     *     by_caller: list<array{user_id: int, name: string, untouched: int, overdue: int, total_stuck: int}>
     * }
     */
    public function slaSummary(
        int $untouchedHours = self::DEFAULT_UNTOUCHED_HOURS,
        int $overdueHours = self::DEFAULT_OVERDUE_HOURS,
    ): array {
        $untouchedByCaller = $this->slaUntouchedQuery($untouchedHours)
            ->select('meeting_with_user_id')
            ->selectRaw('COUNT(*) as cnt')
            ->groupBy('meeting_with_user_id')
            ->pluck('cnt', 'meeting_with_user_id');

        $overdueByCaller = $this->slaOverdueQuery($overdueHours)
            ->select('meeting_with_user_id')
            ->selectRaw('COUNT(*) as cnt')
            ->groupBy('meeting_with_user_id')
            ->pluck('cnt', 'meeting_with_user_id');

        $userIds = $untouchedByCaller->keys()
            ->merge($overdueByCaller->keys())
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values();

        $names = $userIds->isNotEmpty()
            ? User::query()->whereIn('id', $userIds)->pluck('name', 'id')
            : collect();

        $byCaller = [];
        foreach ($userIds as $uid) {
            $u = (int) ($untouchedByCaller[$uid] ?? 0);
            $o = (int) ($overdueByCaller[$uid] ?? 0);
            $byCaller[] = [
                'user_id' => $uid,
                'name' => (string) ($names[$uid] ?? 'Staff'),
                'untouched' => $u,
                'overdue' => $o,
                'total_stuck' => $u + $o,
            ];
        }

        usort($byCaller, fn (array $a, array $b): int => $b['total_stuck'] <=> $a['total_stuck']);

        return [
            'untouched_hours' => $untouchedHours,
            'overdue_hours' => $overdueHours,
            'untouched_total' => (int) $untouchedByCaller->sum(),
            'overdue_total' => (int) $overdueByCaller->sum(),
            'by_caller' => $byCaller,
        ];
    }

    /**
     * List of SLA-stuck leads (untouched > 24h or overdue > 48h).
     *
     * @return list<array<string, mixed>>
     */
    public function slaLeads(
        string $mode = 'untouched',
        ?int $staffUserId = null,
        int $untouchedHours = self::DEFAULT_UNTOUCHED_HOURS,
        int $overdueHours = self::DEFAULT_OVERDUE_HOURS,
        int $limit = 40,
    ): array {
        $query = $mode === 'overdue'
            ? $this->slaOverdueQuery($overdueHours, $staffUserId)
            : $this->slaUntouchedQuery($untouchedHours, $staffUserId);

        return $query
            ->with(['student', 'course', 'classTag', 'meetingWith'])
            ->orderBy('calling_assigned_at')
            ->limit($limit)
            ->get()
            ->map(function (Enquiry $enquiry) use ($mode): array {
                $student = $enquiry->student;

                return [
                    'enquiry_id' => $enquiry->id,
                    'student_id' => $enquiry->student_id,
                    'name' => $student?->name ?? 'Lead',
                    'mobile' => $student?->mobile,
                    'course' => $enquiry->leadClassLabel(),
                    'source' => $enquiry->lead_source?->label() ?? '—',
                    'caller' => $enquiry->meetingWith?->name ?? 'Staff',
                    'assigned_at' => $enquiry->calling_assigned_at?->diffForHumans(),
                    'due_at' => $student?->next_call_followup_at?->diffForHumans(),
                    'reason' => $mode === 'overdue' ? 'Overdue follow-up' : 'Untouched since assignment',
                    'profile_url' => $student ? StudentProfilePage::getUrl(['record' => $student->id]) : '#',
                ];
            })
            ->all();
    }

    /**
     * Reclaim untouched or overdue assigned leads back to Unassigned so a manager
     * can immediately redistribute them via Round-Robin.
     */
    public function reclaimStaleLeads(
        User $actor,
        string $mode = 'untouched',
        ?int $fromStaffId = null,
        int $untouchedHours = self::DEFAULT_UNTOUCHED_HOURS,
        int $overdueHours = self::DEFAULT_OVERDUE_HOURS,
    ): int {
        $query = $mode === 'overdue'
            ? $this->slaOverdueQuery($overdueHours, $fromStaffId)
            : ($mode === 'both'
                ? $this->slaCombinedQuery($untouchedHours, $overdueHours, $fromStaffId)
                : $this->slaUntouchedQuery($untouchedHours, $fromStaffId));

        $reclaimed = 0;
        $affectedStaffIds = [];

        $query->orderBy('id')->chunkById(200, function (Collection $enquiries) use (&$reclaimed, &$affectedStaffIds): void {
            foreach ($enquiries as $enquiry) {
                if ($enquiry->meeting_with_user_id) {
                    $affectedStaffIds[$enquiry->meeting_with_user_id] = $enquiry->meeting_with_user_id;
                }

                $enquiry->update([
                    'meeting_with_user_id' => null,
                    'calling_assigned_at' => null,
                    'calling_assigned_by_user_id' => null,
                    'calling_handoff_note' => null,
                ]);
                $reclaimed++;
            }
        });

        if ($reclaimed > 0) {
            foreach ($affectedStaffIds as $staffId) {
                MyLeadsService::flushStatsCache($staffId);
                CrmCacheInvalidator::afterEnquiryChange($staffId);
            }
            CrmCacheInvalidator::afterEnquiryChange();

            $this->audit->log(
                action: 'Stale Leads Reclaimed',
                auditable: $actor,
                newValues: [
                    'mode' => $mode,
                    'from_staff_id' => $fromStaffId,
                    'reclaimed_count' => $reclaimed,
                    'untouched_hours' => $untouchedHours,
                    'overdue_hours' => $overdueHours,
                ],
                user: $actor,
            );
        }

        return $reclaimed;
    }

    /**
     * Breakdown of Not Interested leads by structured LostReason.
     *
     * @return list<array{reason: string, label: string, count: int, pct: int}>
     */
    public function lostReasonBreakdown(?Carbon $from, ?Carbon $to, ?int $importId = null): array
    {
        return Cache::remember(
            $this->cacheKey('lost_reasons', $from, $to, 'import.'.($importId ?? 'all')),
            self::CACHE_SECONDS,
            function () use ($from, $to, $importId): array {
                $rows = $this->cohortQuery($from, $to, null, $importId)
                    ->where('latest_visit_status', VisitStatus::NotInterested->value)
                    ->selectRaw("COALESCE(lost_reason, 'unspecified') as reason_key, COUNT(*) as cnt")
                    ->groupBy('reason_key')
                    ->orderByDesc('cnt')
                    ->toBase()
                    ->get();

                $total = (int) $rows->sum('cnt');

                if ($total === 0) {
                    return [];
                }

                return $rows->map(function ($row) use ($total): array {
                    $key = (string) $row->reason_key;
                    $enum = LostReason::tryFrom($key);

                    return [
                        'reason' => $key,
                        'label' => $enum?->label() ?? 'Not specified',
                        'count' => (int) $row->cnt,
                        'pct' => (int) round(((int) $row->cnt / $total) * 100),
                    ];
                })->values()->all();
            },
        );
    }

    /**
     * Base lead cohort excluding system-only student imports/direct admissions
     * (unless matched with Central Team) so marketing metrics stay true.
     *
     * @return Builder<Enquiry>
     */
    protected function cohortQuery(?Carbon $from, ?Carbon $to, ?string $sourceFilter = null, ?int $importId = null): Builder
    {
        $query = Enquiry::query()
            ->when($importId !== null, fn (Builder $q) => $q->where('lead_import_id', $importId))
            ->when($importId === null, function (Builder $q): void {
                $q->where(function (Builder $realLead): void {
                    $realLead->whereNotIn('lead_source', [
                        LeadSource::BulkImport->value,
                        LeadSource::DirectAdmission->value,
                    ])->orWhereNotNull('leadsquared_prospect_id');
                });
            });

        if ($from && $to) {
            $query->whereRaw(
                'COALESCE(enquiries.leadsquared_created_at, enquiries.created_at) BETWEEN ? AND ?',
                [$from->toDateTimeString(), $to->toDateTimeString()],
            );
        }

        if (filled($sourceFilter)) {
            $query->where('lead_source', $sourceFilter);
        }

        return $query;
    }

    /**
     * Open assigned leads with 0 calls sitting longer than $hours.
     *
     * @return Builder<Enquiry>
     */
    protected function slaUntouchedQuery(int $hours, ?int $staffUserId = null): Builder
    {
        return Enquiry::query()
            ->openPipelineLeads()
            ->whereNotNull('calling_assigned_at')
            ->whereNotNull('meeting_with_user_id')
            ->where('calling_assigned_at', '<=', now()->subHours($hours))
            ->when($staffUserId, fn (Builder $q) => $q->where('meeting_with_user_id', $staffUserId))
            ->whereHas('student', fn (Builder $s) => $s->where('total_calls', 0));
    }

    /**
     * Open assigned leads with an overdue callback older than $hours.
     *
     * @return Builder<Enquiry>
     */
    protected function slaOverdueQuery(int $hours, ?int $staffUserId = null): Builder
    {
        return Enquiry::query()
            ->openPipelineLeads()
            ->whereNotNull('calling_assigned_at')
            ->whereNotNull('meeting_with_user_id')
            ->when($staffUserId, fn (Builder $q) => $q->where('meeting_with_user_id', $staffUserId))
            ->whereHas('student', function (Builder $s) use ($hours): void {
                $s->whereNotNull('next_call_followup_at')
                    ->where('next_call_followup_at', '<=', now()->subHours($hours));
            });
    }

    /**
     * @return Builder<Enquiry>
     */
    protected function slaCombinedQuery(int $untouchedHours, int $overdueHours, ?int $staffUserId = null): Builder
    {
        return Enquiry::query()
            ->openPipelineLeads()
            ->whereNotNull('calling_assigned_at')
            ->whereNotNull('meeting_with_user_id')
            ->when($staffUserId, fn (Builder $q) => $q->where('meeting_with_user_id', $staffUserId))
            ->where(function (Builder $either) use ($untouchedHours, $overdueHours): void {
                $either->where(function (Builder $u) use ($untouchedHours): void {
                    $u->where('calling_assigned_at', '<=', now()->subHours($untouchedHours))
                        ->whereHas('student', fn (Builder $s) => $s->where('total_calls', 0));
                })->orWhereHas('student', function (Builder $s) use ($overdueHours): void {
                    $s->whereNotNull('next_call_followup_at')
                        ->where('next_call_followup_at', '<=', now()->subHours($overdueHours));
                });
            });
    }

    protected function applyStudentSearch(Builder $query, ?string $search): void
    {
        if (! filled($search)) {
            return;
        }

        $term = '%'.addcslashes(trim((string) $search), '%_\\').'%';
        $digits = preg_replace('/\D+/', '', (string) $search) ?? '';

        $query->where(function (Builder $inner) use ($term, $digits): void {
            $inner->where('enquiry_number', 'like', $term)
                ->orWhereHas('student', function (Builder $s) use ($term, $digits): void {
                    $s->where('name', 'like', $term)
                        ->orWhere('father_name', 'like', $term);
                    if (strlen($digits) >= 4) {
                        $s->orWhere('mobile', 'like', '%'.$digits.'%');
                    }
                });
        });
    }
}
