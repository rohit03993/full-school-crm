<?php

namespace App\Services;

use App\Enums\CallStatus;
use App\Enums\CrmPermission;
use App\Enums\EnrolledCallPurpose;
use App\Enums\RoleName;
use App\Enums\StudentStatus;
use App\Enums\VisitStatus;
use App\Models\Enquiry;
use App\Models\Student;
use App\Models\StudentCall;
use App\Models\User;
use App\Models\Visit;
use App\Support\CrmAccess;
use App\Support\CrmPagination;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class CallReportService
{
    /**
     * @param  array<string, mixed>  $input
     * @return array{
     *     from: string,
     *     to: string,
     *     connection: string,
     *     call_status: ?string,
     *     visit_status: ?string,
     *     call_type: string,
     *     purpose: ?string,
     *     search: string,
     *     staff_user_id: ?int
     * }
     */
    public function normalizeFilters(array $input, User $viewer): array
    {
        $from = filled($input['from'] ?? null)
            ? Carbon::parse($input['from'])->toDateString()
            : today()->subDays(6)->toDateString();

        $to = filled($input['to'] ?? null)
            ? Carbon::parse($input['to'])->toDateString()
            : today()->toDateString();

        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        $staffUserId = null;
        if ($this->canViewAllStaff($viewer)) {
            $staffUserId = filled($input['staff_user_id'] ?? null)
                ? (int) $input['staff_user_id']
                : null;
        }

        $purpose = filled($input['purpose'] ?? null) ? (string) $input['purpose'] : null;
        if ($purpose !== null && EnrolledCallPurpose::tryFrom($purpose) === null) {
            $purpose = null;
        }

        $rawScope = (string) ($input['scope'] ?? 'all');
        $scope = in_array($rawScope, ['all', 'leads', 'enrolled'], true) ? $rawScope : 'all';

        // Selecting an enrolled-student call purpose automatically broadens out of leads-only scope.
        if ($purpose !== null && $scope === 'leads') {
            $scope = 'enrolled';
        }

        return [
            'from' => $from,
            'to' => $to,
            'scope' => $scope,
            'connection' => in_array($input['connection'] ?? 'all', ['all', 'connected', 'not_connected'], true)
                ? ($input['connection'] ?? 'all')
                : 'all',
            'call_status' => filled($input['call_status'] ?? null) ? (string) $input['call_status'] : null,
            'visit_status' => filled($input['visit_status'] ?? null) ? (string) $input['visit_status'] : null,
            'call_type' => in_array($input['call_type'] ?? 'all', ['all', 'new', 'followup'], true)
                ? ($input['call_type'] ?? 'all')
                : 'all',
            'purpose' => $purpose,
            'search' => trim((string) ($input['search'] ?? '')),
            'staff_user_id' => $staffUserId,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{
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
    public function summary(array $filters, User $viewer): array
    {
        $base = $this->filteredQuery($filters, $viewer);
        $total = (clone $base)->count();
        $connected = (clone $base)->where('call_status', CallStatus::Connected)->count();
        $notConnected = (clone $base)->whereIn('call_status', CallStatus::notConnectedValues())->count();
        $visitScheduled = (clone $base)->where('visit_status_changed_to', VisitStatus::VisitScheduled)->count();

        $talkSeconds = (int) ((clone $base)
            ->where('call_status', CallStatus::Connected)
            ->selectRaw('COALESCE(SUM(COALESCE(duration_minutes, 0) * 60 + COALESCE(duration_seconds, 0)), 0) as total_seconds')
            ->value('total_seconds') ?? 0);

        $avgTalkSeconds = $connected > 0 ? (int) round($talkSeconds / $connected) : 0;

        $breakdown = $this->newVsFollowUpBreakdown($filters, $viewer);

        return [
            'total' => $total,
            'connected' => $connected,
            'not_connected' => $notConnected,
            'new_calls' => $breakdown['new_calls'],
            'followup_calls' => $breakdown['followup_calls'],
            'talk_seconds' => $talkSeconds,
            'talk_time_label' => $this->formatDuration($talkSeconds),
            'avg_talk_seconds' => $avgTalkSeconds,
            'avg_talk_label' => $connected > 0 ? $this->formatDuration($avgTalkSeconds) : '—',
            'visit_scheduled' => $visitScheduled,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function calls(array $filters, User $viewer, ?int $perPage = null, ?int $page = null): LengthAwarePaginator
    {
        $query = $this->filteredQuery($filters, $viewer)
            ->with(['student', 'staff', 'enquiry.course', 'enquiry.classTag'])
            ->orderByDesc('called_at');

        $perPage = $perPage ?? CrmPagination::PER_PAGE;

        return $page !== null
            ? $query->paginate($perPage, ['*'], 'page', $page)
            : $query->paginate($perPage);
    }

    /**
     * @return Collection<int, User>
     */
    public function staffOptions(): Collection
    {
        return User::query()
            ->where('is_active', true)
            ->whereHas('roles', fn (Builder $query) => $query->whereIn('name', [
                RoleName::SuperAdmin->value,
                RoleName::Staff->value,
            ]))
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    public function canViewAllStaff(User $viewer): bool
    {
        return CrmAccess::can($viewer, CrmPermission::LeadsReassign);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return list<array{
     *     user_id: int,
     *     name: string,
     *     assigned: int,
     *     waiting: int,
     *     followups_due: int,
     *     student_followups_due: int,
     *     calls: int,
     *     connected: int,
     *     connected_rate: int,
     *     talk_seconds: int,
     *     talk_time_label: string,
     *     avg_talk_seconds: int,
     *     avg_talk_label: string,
     *     short_connected_calls: int,
     *     avg_speed_to_lead_minutes: ?int,
     *     speed_to_lead_label: string,
     *     visit_scheduled: int,
     *     campus_visits: int,
     *     admissions: int,
     *     interested: int,
     *     admission_ready: int,
     *     not_interested: int
     * }>
     */
    public function callerProductivity(array $filters, User $viewer, bool $leadsOnly = false): array
    {
        $from = Carbon::parse($filters['from'])->startOfDay();
        $to = Carbon::parse($filters['to'])->endOfDay();
        $now = now();
        $today = today()->toDateString();
        $onlyUserId = $this->canViewAllStaff($viewer) ? null : $viewer->id;
        $isLeadsOnly = $leadsOnly || (($filters['scope'] ?? 'all') === 'leads');
        $isEnrolledOnly = ! $leadsOnly && (($filters['scope'] ?? 'all') === 'enrolled');

        $callsQuery = StudentCall::query()
            ->whereBetween('called_at', [$from, $to])
            ->when($onlyUserId, fn (Builder $query) => $query->where('user_id', $onlyUserId));

        if ($isLeadsOnly) {
            $this->applyLeadCallsOnlyScope($callsQuery);
        } elseif ($isEnrolledOnly) {
            $this->applyEnrolledCallsOnlyScope($callsQuery);
        }

        $calls = $callsQuery
            ->select('user_id')
            ->selectRaw('COUNT(*) as calls')
            ->selectRaw('COUNT(DISTINCT student_id) as unique_leads')
            ->selectRaw('COUNT(DISTINCT DATE(called_at)) as active_days')
            ->selectRaw('MIN(called_at) as first_call_at')
            ->selectRaw('MAX(called_at) as last_call_at')
            ->selectRaw('SUM(CASE WHEN call_status = ? THEN 1 ELSE 0 END) as connected', [CallStatus::Connected->value])
            ->selectRaw('SUM(CASE WHEN call_status = ? THEN (COALESCE(duration_minutes, 0) * 60 + COALESCE(duration_seconds, 0)) ELSE 0 END) as talk_seconds', [CallStatus::Connected->value])
            ->selectRaw('SUM(CASE WHEN call_status = ? AND (COALESCE(duration_minutes, 0) * 60 + COALESCE(duration_seconds, 0)) < 15 THEN 1 ELSE 0 END) as short_connected_calls', [CallStatus::Connected->value])
            ->selectRaw('SUM(CASE WHEN visit_status_changed_to = ? THEN 1 ELSE 0 END) as visit_scheduled', [VisitStatus::VisitScheduled->value])
            ->selectRaw('SUM(CASE WHEN visit_status_changed_to = ? THEN 1 ELSE 0 END) as interested', [VisitStatus::Interested->value])
            ->selectRaw('SUM(CASE WHEN visit_status_changed_to = ? THEN 1 ELSE 0 END) as admission_ready', [VisitStatus::AdmissionReady->value])
            ->selectRaw('SUM(CASE WHEN visit_status_changed_to = ? THEN 1 ELSE 0 END) as not_interested', [VisitStatus::NotInterested->value])
            ->selectRaw('SUM(CASE WHEN visit_status_changed_to = ? THEN 1 ELSE 0 END) as unreachable', [VisitStatus::Unreachable->value])
            ->groupBy('user_id')
            ->get()
            ->keyBy('user_id');

        $assigned = Enquiry::query()
            ->whereNotNull('calling_assigned_at')
            ->whereNotNull('meeting_with_user_id')
            ->when($onlyUserId, fn (Builder $query) => $query->where('meeting_with_user_id', $onlyUserId))
            ->select('meeting_with_user_id')
            ->selectRaw('COUNT(*) as assigned')
            ->groupBy('meeting_with_user_id')
            ->pluck('assigned', 'meeting_with_user_id');

        $waiting = DB::table('enquiries as e')
            ->join('students as s', 's.id', '=', 'e.student_id')
            ->whereNull('e.deleted_at')
            ->whereNull('s.deleted_at')
            ->whereNotNull('e.calling_assigned_at')
            ->whereNotNull('e.meeting_with_user_id')
            ->when($onlyUserId, fn ($query) => $query->where('e.meeting_with_user_id', $onlyUserId))
            ->where(function ($statusQuery): void {
                $statusQuery->whereNull('e.latest_visit_status')
                    ->orWhereNotIn('e.latest_visit_status', VisitStatus::terminalValues());
            })
            ->where('s.is_call_blocked', false)
            ->where('s.status', '!=', StudentStatus::Enrolled->value)
            ->whereNotExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('enrollments')
                    ->whereColumn('enrollments.student_id', 's.id')
                    ->where('enrollments.is_active', true);
            })
            ->where(function ($query) use ($now, $today): void {
                $query->where(function ($inner): void {
                    $inner->whereNull('s.next_call_followup_at')
                        ->where('s.total_calls', 0);
                })->orWhere(function ($inner) use ($today): void {
                    $inner->whereNotNull('s.next_call_followup_at')
                        ->whereDate('s.next_call_followup_at', '<', $today);
                })->orWhere(function ($inner) use ($now, $today): void {
                    $inner->whereNotNull('s.next_call_followup_at')
                        ->whereDate('s.next_call_followup_at', $today)
                        ->where(function ($called) use ($now, $today): void {
                            $called->whereNull('s.last_call_at')
                                ->orWhereDate('s.last_call_at', '<', $today)
                                ->orWhere(function ($sameDay) use ($now): void {
                                    $sameDay->where('s.next_call_followup_at', '<=', $now)
                                        ->whereColumn('s.next_call_followup_at', '>=', 's.last_call_at');
                                });
                        });
                });
            })
            ->groupBy('e.meeting_with_user_id')
            ->selectRaw('e.meeting_with_user_id as user_id, COUNT(DISTINCT s.id) as waiting')
            ->pluck('waiting', 'user_id');

        $followupsDue = DB::table('enquiries as e')
            ->join('students as s', 's.id', '=', 'e.student_id')
            ->whereNull('e.deleted_at')
            ->whereNull('s.deleted_at')
            ->whereNotNull('e.calling_assigned_at')
            ->whereNotNull('e.meeting_with_user_id')
            ->when($onlyUserId, fn ($query) => $query->where('e.meeting_with_user_id', $onlyUserId))
            ->where(function ($statusQuery): void {
                $statusQuery->whereNull('e.latest_visit_status')
                    ->orWhereNotIn('e.latest_visit_status', VisitStatus::terminalValues());
            })
            ->where('s.is_call_blocked', false)
            ->where('s.status', '!=', StudentStatus::Enrolled->value)
            ->whereNotExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('enrollments')
                    ->whereColumn('enrollments.student_id', 's.id')
                    ->where('enrollments.is_active', true);
            })
            ->whereNotNull('s.next_call_followup_at')
            ->whereDate('s.next_call_followup_at', '<=', $today)
            ->groupBy('e.meeting_with_user_id')
            ->selectRaw('e.meeting_with_user_id as user_id, COUNT(DISTINCT s.id) as followups_due')
            ->pluck('followups_due', 'user_id');

        $until7d = today()->addDays(7)->toDateString();
        $followupsUpcoming = DB::table('enquiries as e')
            ->join('students as s', 's.id', '=', 'e.student_id')
            ->whereNull('e.deleted_at')
            ->whereNull('s.deleted_at')
            ->whereNotNull('e.calling_assigned_at')
            ->whereNotNull('e.meeting_with_user_id')
            ->when($onlyUserId, fn ($query) => $query->where('e.meeting_with_user_id', $onlyUserId))
            ->where(function ($statusQuery): void {
                $statusQuery->whereNull('e.latest_visit_status')
                    ->orWhereNotIn('e.latest_visit_status', VisitStatus::terminalValues());
            })
            ->where('s.is_call_blocked', false)
            ->where('s.status', '!=', StudentStatus::Enrolled->value)
            ->whereNotExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('enrollments')
                    ->whereColumn('enrollments.student_id', 's.id')
                    ->where('enrollments.is_active', true);
            })
            ->whereNotNull('s.next_call_followup_at')
            ->whereDate('s.next_call_followup_at', '>', $today)
            ->whereDate('s.next_call_followup_at', '<=', $until7d)
            ->groupBy('e.meeting_with_user_id')
            ->selectRaw('e.meeting_with_user_id as user_id, COUNT(DISTINCT s.id) as followups_upcoming')
            ->pluck('followups_upcoming', 'user_id');

        $latestCalls = DB::table('student_calls')
            ->select('student_id', DB::raw('MAX(id) as last_call_id'))
            ->groupBy('student_id');

        $studentFollowupsDue = $isLeadsOnly
            ? collect()
            : DB::table('students as s')
                ->joinSub($latestCalls, 'latest', 'latest.student_id', '=', 's.id')
                ->join('student_calls as sc', 'sc.id', '=', 'latest.last_call_id')
                ->whereNull('s.deleted_at')
                ->where('s.is_call_blocked', false)
                ->whereNotNull('s.next_call_followup_at')
                ->whereDate('s.next_call_followup_at', '<=', $today)
                ->when($onlyUserId, fn ($query) => $query->where('sc.user_id', $onlyUserId))
                ->whereExists(function ($query): void {
                    $query->selectRaw('1')
                        ->from('enrollments')
                        ->whereColumn('enrollments.student_id', 's.id')
                        ->where('enrollments.is_active', true);
                })
                ->groupBy('sc.user_id')
                ->selectRaw('sc.user_id as user_id, COUNT(DISTINCT s.id) as student_followups_due')
                ->pluck('student_followups_due', 'user_id');

        $studentFollowupsUpcoming = $isLeadsOnly
            ? collect()
            : DB::table('students as s')
                ->joinSub($latestCalls, 'latest', 'latest.student_id', '=', 's.id')
                ->join('student_calls as sc', 'sc.id', '=', 'latest.last_call_id')
                ->whereNull('s.deleted_at')
                ->where('s.is_call_blocked', false)
                ->whereNotNull('s.next_call_followup_at')
                ->whereDate('s.next_call_followup_at', '>', $today)
                ->whereDate('s.next_call_followup_at', '<=', $until7d)
                ->when($onlyUserId, fn ($query) => $query->where('sc.user_id', $onlyUserId))
                ->whereExists(function ($query): void {
                    $query->selectRaw('1')
                        ->from('enrollments')
                        ->whereColumn('enrollments.student_id', 's.id')
                        ->where('enrollments.is_active', true);
                })
                ->groupBy('sc.user_id')
                ->selectRaw('sc.user_id as user_id, COUNT(DISTINCT s.id) as student_followups_upcoming')
                ->pluck('student_followups_upcoming', 'user_id');

        $campusVisits = Visit::query()
            ->realCampusVisits()
            ->whereDate('visits.visit_date', '>=', $from->toDateString())
            ->whereDate('visits.visit_date', '<=', $to->toDateString())
            ->join('enquiries as e', 'e.student_id', '=', 'visits.student_id')
            ->whereNull('e.deleted_at')
            ->whereNotNull('e.calling_assigned_at')
            ->whereNotNull('e.meeting_with_user_id')
            ->when($onlyUserId, fn ($query) => $query->where('e.meeting_with_user_id', $onlyUserId))
            ->groupBy('e.meeting_with_user_id')
            ->selectRaw('e.meeting_with_user_id as user_id, COUNT(DISTINCT visits.student_id) as campus_visits')
            ->pluck('campus_visits', 'user_id');

        $admissions = DB::table('enrollments as enr')
            ->join('enquiries as e', 'e.student_id', '=', 'enr.student_id')
            ->where('enr.is_active', true)
            ->whereBetween('enr.enrolled_at', [$from, $to])
            ->whereNull('e.deleted_at')
            ->whereNotNull('e.calling_assigned_at')
            ->whereNotNull('e.meeting_with_user_id')
            ->when($onlyUserId, fn ($query) => $query->where('e.meeting_with_user_id', $onlyUserId))
            ->groupBy('e.meeting_with_user_id')
            ->selectRaw('e.meeting_with_user_id as user_id, COUNT(DISTINCT enr.student_id) as admissions')
            ->pluck('admissions', 'user_id');

        $speedToLeadMinutes = $this->speedToLeadMinutesByCaller($from, $to, $onlyUserId);

        $userIds = $calls->keys()
            ->when(! $isEnrolledOnly, fn ($ids) => $ids
                ->merge($assigned->keys())
                ->merge($waiting->keys())
                ->merge($followupsDue->keys())
                ->merge($campusVisits->keys())
                ->merge($admissions->keys()))
            ->when(! $isLeadsOnly, fn ($ids) => $ids->merge($studentFollowupsDue->keys()))
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values();

        if ($userIds->isEmpty()) {
            return [];
        }

        $names = User::query()
            ->whereIn('id', $userIds)
            ->pluck('name', 'id');

        $rows = [];

        foreach ($userIds as $userId) {
            $callRow = $calls->get($userId);
            $callCount = (int) ($callRow->calls ?? 0);
            $uniqueLeads = (int) ($callRow->unique_leads ?? 0);
            $activeDays = (int) ($callRow->active_days ?? 0);
            $connected = (int) ($callRow->connected ?? 0);
            $shortConnected = (int) ($callRow->short_connected_calls ?? 0);
            $talkSeconds = (int) ($callRow->talk_seconds ?? 0);
            $avgTalkSeconds = $connected > 0 ? (int) round($talkSeconds / $connected) : 0;
            $speedMinutes = $speedToLeadMinutes[$userId] ?? null;
            $visitScheduled = (int) ($callRow->visit_scheduled ?? 0);
            $campusVisitCount = (int) ($campusVisits[$userId] ?? 0);
            $firstCallAt = $callRow?->first_call_at ? Carbon::parse($callRow->first_call_at) : null;
            $lastCallAt = $callRow?->last_call_at ? Carbon::parse($callRow->last_call_at) : null;
            $activeWindowLabel = $firstCallAt && $lastCallAt
                ? ($firstCallAt->equalTo($lastCallAt)
                    ? $firstCallAt->format('h:i A')
                    : $firstCallAt->format('h:i A').' – '.$lastCallAt->format('h:i A'))
                : null;

            $rows[] = [
                'user_id' => $userId,
                'name' => (string) ($names[$userId] ?? 'Staff'),
                'assigned' => (int) ($assigned[$userId] ?? 0),
                'waiting' => (int) ($waiting[$userId] ?? 0),
                'followups_due' => (int) ($followupsDue[$userId] ?? 0),
                'followups_upcoming' => (int) ($followupsUpcoming[$userId] ?? 0),
                'student_followups_due' => (int) ($studentFollowupsDue[$userId] ?? 0),
                'student_followups_upcoming' => (int) ($studentFollowupsUpcoming[$userId] ?? 0),
                'active_window_label' => $activeWindowLabel,
                'calls' => $callCount,
                'unique_leads' => $uniqueLeads,
                'active_days' => $activeDays,
                'calls_per_day' => $activeDays > 0 ? (int) round($callCount / $activeDays) : 0,
                'connected' => $connected,
                'connected_rate' => $callCount > 0 ? (int) round(($connected / $callCount) * 100) : 0,
                'talk_seconds' => $talkSeconds,
                'talk_time_label' => $talkSeconds > 0 ? $this->formatDuration($talkSeconds) : '0m',
                'avg_talk_seconds' => $avgTalkSeconds,
                'avg_talk_label' => $connected > 0 ? $this->formatDuration($avgTalkSeconds) : '—',
                'short_connected_calls' => $shortConnected,
                'very_short_pct' => $connected > 0 ? (int) round(($shortConnected / $connected) * 100) : 0,
                'avg_speed_to_lead_minutes' => $speedMinutes,
                'speed_to_lead_label' => $this->formatSpeedToLead($speedMinutes),
                'visit_scheduled' => $visitScheduled,
                'campus_visits' => $campusVisitCount,
                'show_up_pct' => $visitScheduled > 0 ? (int) round(($campusVisitCount / $visitScheduled) * 100) : 0,
                'admissions' => (int) ($admissions[$userId] ?? 0),
                'interested' => (int) ($callRow->interested ?? 0),
                'admission_ready' => (int) ($callRow->admission_ready ?? 0),
                'not_interested' => (int) ($callRow->not_interested ?? 0),
                'unreachable' => (int) ($callRow->unreachable ?? 0),
            ];
        }

        usort($rows, function (array $left, array $right): int {
            if ($left['calls'] !== $right['calls']) {
                return $right['calls'] <=> $left['calls'];
            }

            if ($left['waiting'] !== $right['waiting']) {
                return $right['waiting'] <=> $left['waiting'];
            }

            return strcasecmp($left['name'], $right['name']);
        });

        return $rows;
    }

    public function isNewCall(StudentCall $call): bool
    {
        $firstId = StudentCall::query()
            ->where('student_id', $call->student_id)
            ->min('id');

        return $firstId !== null && (int) $firstId === (int) $call->id;
    }

    /**
     * @param  iterable<int, StudentCall>|\Illuminate\Contracts\Pagination\Paginator  $calls
     * @return array<int, int> student_id => first_call_id
     */
    public function firstCallIdsFor(iterable $calls): array
    {
        $rows = $calls instanceof LengthAwarePaginator
            ? $calls->getCollection()
            : Collection::make($calls);

        $studentIds = $rows->pluck('student_id')->unique()->filter()->values();

        if ($studentIds->isEmpty()) {
            return [];
        }

        return StudentCall::query()
            ->whereIn('student_id', $studentIds)
            ->selectRaw('student_id, MIN(id) as first_call_id')
            ->groupBy('student_id')
            ->pluck('first_call_id', 'student_id')
            ->all();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<StudentCall>
     */
    public function filteredQueryForExport(array $filters, User $viewer): Builder
    {
        return $this->filteredQuery($filters, $viewer);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<StudentCall>
     */
    protected function filteredQuery(array $filters, User $viewer): Builder
    {
        $from = Carbon::parse($filters['from'])->startOfDay();
        $to = Carbon::parse($filters['to'])->endOfDay();

        $query = StudentCall::query()
            ->whereBetween('called_at', [$from, $to]);

        $scope = $filters['scope'] ?? 'all';
        if ($scope === 'leads') {
            $this->applyLeadCallsOnlyScope($query);
        } elseif ($scope === 'enrolled') {
            $this->applyEnrolledCallsOnlyScope($query);
        }

        if ($this->canViewAllStaff($viewer)) {
            if ($filters['staff_user_id']) {
                $query->where('user_id', $filters['staff_user_id']);
            }
        } else {
            $query->where('user_id', $viewer->id);
        }

        $connection = $filters['connection'] ?? 'all';
        if ($connection === 'connected') {
            $query->where('call_status', CallStatus::Connected);
        } elseif ($connection === 'not_connected') {
            $query->whereIn('call_status', CallStatus::notConnectedValues());
        }

        if ($filters['call_status']) {
            $query->where('call_status', $filters['call_status']);
        }

        if ($filters['visit_status']) {
            $query->where('visit_status_changed_to', $filters['visit_status']);
        }

        if ($filters['purpose'] ?? null) {
            $query->where('call_purpose', $filters['purpose']);
        }

        if ($filters['search'] !== '') {
            $term = $filters['search'];
            $digits = preg_replace('/\D/', '', $term);

            $query->whereHas('student', function (Builder $studentQuery) use ($term, $digits): void {
                $studentQuery->where('name', 'like', '%'.$term.'%')
                    ->orWhere('father_name', 'like', '%'.$term.'%');

                if (filled($digits)) {
                    $studentQuery->orWhere('mobile', 'like', '%'.$digits.'%');
                }
            });
        }

        $this->applyCallTypeFilter($query, $filters['call_type'] ?? 'all');

        return $query;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{new_calls: int, followup_calls: int}
     */
    protected function newVsFollowUpBreakdown(array $filters, User $viewer): array
    {
        $from = Carbon::parse($filters['from'])->startOfDay();
        $to = Carbon::parse($filters['to'])->endOfDay();
        $table = (new StudentCall)->getTable();

        $firstCallSub = DB::table($table)
            ->select('student_id', DB::raw('MIN(id) as first_call_id'))
            ->groupBy('student_id');

        $query = DB::table($table.' as sc')
            ->joinSub($firstCallSub, 'fc', fn ($join) => $join->on('fc.student_id', '=', 'sc.student_id'))
            ->whereBetween('sc.called_at', [$from, $to]);

        $scope = $filters['scope'] ?? 'all';
        if ($scope === 'leads') {
            $query->whereNull('sc.call_purpose')
                ->whereNull('sc.student_case_id')
                ->where(function (QueryBuilder $leadCall): void {
                    $leadCall->whereNotNull('sc.enquiry_id')
                        ->orWhereNotExists(function ($enr): void {
                            $enr->selectRaw('1')
                                ->from('enrollments')
                                ->whereColumn('enrollments.student_id', 'sc.student_id')
                                ->where('enrollments.is_active', true);
                        });
                });
        } elseif ($scope === 'enrolled') {
            $query->where(function (QueryBuilder $enrolledCall): void {
                $enrolledCall->whereNotNull('sc.call_purpose')
                    ->orWhereNotNull('sc.student_case_id')
                    ->orWhere(function (QueryBuilder $unlinked): void {
                        $unlinked->whereNull('sc.enquiry_id')
                            ->whereExists(function ($enr): void {
                                $enr->selectRaw('1')
                                    ->from('enrollments')
                                    ->whereColumn('enrollments.student_id', 'sc.student_id')
                                    ->where('enrollments.is_active', true);
                            });
                    });
            });
        }

        if ($this->canViewAllStaff($viewer)) {
            if ($filters['staff_user_id']) {
                $query->where('sc.user_id', $filters['staff_user_id']);
            }
        } else {
            $query->where('sc.user_id', $viewer->id);
        }

        $connection = $filters['connection'] ?? 'all';
        if ($connection === 'connected') {
            $query->where('sc.call_status', CallStatus::Connected->value);
        } elseif ($connection === 'not_connected') {
            $query->whereIn('sc.call_status', CallStatus::notConnectedValues());
        }

        if ($filters['call_status']) {
            $query->where('sc.call_status', $filters['call_status']);
        }

        if ($filters['visit_status']) {
            $query->where('sc.visit_status_changed_to', $filters['visit_status']);
        }

        if ($filters['purpose'] ?? null) {
            $query->where('sc.call_purpose', $filters['purpose']);
        }

        if ($filters['search'] !== '') {
            $term = $filters['search'];
            $digits = preg_replace('/\D/', '', $term);

            $query->join('students as st', 'st.id', '=', 'sc.student_id')
                ->where(function (QueryBuilder $inner) use ($term, $digits): void {
                    $inner->where('st.name', 'like', '%'.$term.'%')
                        ->orWhere('st.father_name', 'like', '%'.$term.'%');

                    if (filled($digits)) {
                        $inner->orWhere('st.mobile', 'like', '%'.$digits.'%');
                    }
                });
        }

        $callType = $filters['call_type'] ?? 'all';
        if ($callType === 'new') {
            $query->whereColumn('sc.id', 'fc.first_call_id');
        } elseif ($callType === 'followup') {
            $query->whereColumn('sc.id', '<>', 'fc.first_call_id');
        }

        $row = $query
            ->selectRaw('SUM(CASE WHEN sc.id = fc.first_call_id THEN 1 ELSE 0 END) as new_calls')
            ->selectRaw('SUM(CASE WHEN sc.id <> fc.first_call_id THEN 1 ELSE 0 END) as followup_calls')
            ->first();

        return [
            'new_calls' => (int) ($row->new_calls ?? 0),
            'followup_calls' => (int) ($row->followup_calls ?? 0),
        ];
    }

    /**
     * Restrict a StudentCall Eloquent query to pure lead/sales calls — excludes enrolled
     * student service calls (call_purpose set) and support case calls (student_case_id set).
     *
     * @param  Builder<StudentCall>  $query
     */
    protected function applyLeadCallsOnlyScope(Builder $query): void
    {
        $query->whereNull('call_purpose')
            ->whereNull('student_case_id')
            ->where(function (Builder $leadCall): void {
                $leadCall->whereNotNull('enquiry_id')
                    ->orWhereHas('student', fn (Builder $student) => $student->whereDoesntHave('activeEnrollment'));
            });
    }

    /**
     * Restrict a StudentCall Eloquent query to enrolled-student / academic / case calls only.
     *
     * @param  Builder<StudentCall>  $query
     */
    protected function applyEnrolledCallsOnlyScope(Builder $query): void
    {
        $query->where(function (Builder $enrolledCall): void {
            $enrolledCall->whereNotNull('call_purpose')
                ->orWhereNotNull('student_case_id')
                ->orWhere(function (Builder $unlinked): void {
                    $unlinked->whereNull('enquiry_id')
                        ->whereHas('student', fn (Builder $student) => $student->whereHas('activeEnrollment'));
                });
        });
    }

    protected function applyCallTypeFilter(Builder $query, string $callType): void
    {
        if ($callType === 'all') {
            return;
        }

        $table = $query->getModel()->getTable();

        if ($callType === 'new') {
            $query->whereRaw("{$table}.id = (SELECT MIN(sc2.id) FROM {$table} sc2 WHERE sc2.student_id = {$table}.student_id)");
        } else {
            $query->whereRaw("{$table}.id <> (SELECT MIN(sc2.id) FROM {$table} sc2 WHERE sc2.student_id = {$table}.student_id)");
        }
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{title: string, total: int, rows: list<array{student_id: int, name: string, mobile: string, father: string, school: string, meta: string}>}
     */
    public function callerMetricList(int $userId, string $metric, array $filters, User $viewer): array
    {
        if (! $this->canViewAllStaff($viewer) && $userId !== $viewer->id) {
            return ['title' => '', 'total' => 0, 'rows' => []];
        }

        $callerName = (string) (User::query()->whereKey($userId)->value('name') ?: 'Caller');
        $from = Carbon::parse($filters['from'])->startOfDay();
        $to = Carbon::parse($filters['to'])->endOfDay();
        $limit = 12;

        $labels = [
            'assigned' => 'Assigned leads',
            'waiting' => 'Still to call',
            'followups_due' => 'Lead follow-ups (Due / Overdue)',
            'followups_upcoming' => 'Lead follow-ups (Next 7 days)',
            'student_followups_due' => 'Student follow-ups (Due)',
            'student_followups_upcoming' => 'Student follow-ups (Next 7 days)',
            'calls' => 'Calls',
            'connected' => 'Connected calls',
            'visit_scheduled' => 'Visits scheduled',
            'campus_visits' => 'Campus visits',
            'admissions' => 'Admissions converted',
            'interested' => 'Interested',
            'admission_ready' => 'Admission ready',
            'not_interested' => 'Not interested',
        ];

        if (! isset($labels[$metric])) {
            return ['title' => '', 'total' => 0, 'rows' => []];
        }

        if ($metric === 'campus_visits') {
            $query = Visit::query()
                ->realCampusVisits()
                ->whereDate('visits.visit_date', '>=', $from->toDateString())
                ->whereDate('visits.visit_date', '<=', $to->toDateString())
                ->whereHas('student.enquiries', function (Builder $e) use ($userId): void {
                    $e->where('meeting_with_user_id', $userId)
                        ->whereNotNull('calling_assigned_at');
                })
                ->with(['student.enquiries.schoolTag']);

            $total = (clone $query)->distinct('student_id')->count('student_id');
            $rows = $query->orderByDesc('visit_date')
                ->orderByDesc('id')
                ->limit($limit)
                ->get()
                ->unique('student_id')
                ->map(fn (Visit $visit): array => $this->callerListRow(
                    $visit->student,
                    'Visited '.($visit->visit_date?->format('d M Y') ?: ''),
                    viewer: $viewer,
                ))
                ->values()
                ->all();

            return [
                'title' => $callerName.' · '.$labels[$metric],
                'total' => $total,
                'rows' => $rows,
            ];
        }

        if ($metric === 'admissions') {
            $query = Student::query()
                ->whereHas('activeEnrollment', fn (Builder $enr) => $enr->whereBetween('enrolled_at', [$from, $to]))
                ->whereHas('enquiries', function (Builder $e) use ($userId): void {
                    $e->where('meeting_with_user_id', $userId)
                        ->whereNotNull('calling_assigned_at');
                })
                ->with(['activeEnrollment', 'enquiries.schoolTag']);

            $total = (clone $query)->count();
            $rows = $query->orderByDesc('id')->limit($limit)->get()->map(function (Student $student) use ($viewer): array {
                $enrolledAt = $student->activeEnrollment?->enrolled_at?->format('d M Y');

                return $this->callerListRow(
                    $student,
                    $enrolledAt ? 'Enrolled '.$enrolledAt : 'Enrolled',
                    viewer: $viewer,
                );
            })->all();

            return [
                'title' => $callerName.' · '.$labels[$metric],
                'total' => $total,
                'rows' => $rows,
            ];
        }

        if ($metric === 'assigned') {
            $query = Enquiry::query()
                ->where('meeting_with_user_id', $userId)
                ->whereNotNull('calling_assigned_at')
                ->with(['student', 'schoolTag']);
            $total = (clone $query)->count();
            $rows = $query->orderByDesc('calling_assigned_at')->limit($limit)->get()->map(function (Enquiry $enquiry) use ($viewer): array {
                return $this->callerListRow(
                    $enquiry->student,
                    'Assigned '.($enquiry->calling_assigned_at?->format('d M') ?: ''),
                    (string) ($enquiry->schoolTag?->name ?: ''),
                    $viewer,
                );
            })->all();

            return [
                'title' => $callerName.' · '.$labels[$metric],
                'total' => $total,
                'rows' => $rows,
            ];
        }

        if (in_array($metric, ['calls', 'connected', 'visit_scheduled', 'interested', 'admission_ready', 'not_interested'], true)) {
            $query = StudentCall::query()
                ->where('user_id', $userId)
                ->whereBetween('called_at', [$from, $to])
                ->with(['student.enquiries.schoolTag']);

            $scope = $filters['scope'] ?? 'all';
            if ($scope === 'leads') {
                $this->applyLeadCallsOnlyScope($query);
            } elseif ($scope === 'enrolled') {
                $this->applyEnrolledCallsOnlyScope($query);
            }

            if ($metric === 'connected') {
                $query->where('call_status', CallStatus::Connected);
            } elseif ($metric === 'visit_scheduled') {
                $query->where('visit_status_changed_to', VisitStatus::VisitScheduled);
            } elseif ($metric === 'interested') {
                $query->where('visit_status_changed_to', VisitStatus::Interested);
            } elseif ($metric === 'admission_ready') {
                $query->where('visit_status_changed_to', VisitStatus::AdmissionReady);
            } elseif ($metric === 'not_interested') {
                $query->where('visit_status_changed_to', VisitStatus::NotInterested);
            }

            $total = (clone $query)->count();
            $rows = $query->orderByDesc('called_at')->limit($limit)->get()->map(function (StudentCall $call) use ($viewer): array {
                $followUpAt = $call->next_followup_at ?? $call->student?->next_call_followup_at;
                $meta = trim(($call->called_at?->format('d M, h:i A') ?: '').' · '.($call->call_status?->label() ?: ''));
                if ($followUpAt) {
                    $meta .= ' · Next: '.$followUpAt->format('d M, h:i A');
                }

                return $this->callerListRow(
                    $call->student,
                    $meta,
                    viewer: $viewer,
                );
            })->all();

            return [
                'title' => $callerName.' · '.$labels[$metric],
                'total' => $total,
                'rows' => $rows,
            ];
        }

        $students = Student::query()
            ->where('is_call_blocked', false)
            ->whereNull('deleted_at');

        if (in_array($metric, ['student_followups_due', 'student_followups_upcoming'], true)) {
            $students->whereHas('activeEnrollment')
                ->whereNotNull('next_call_followup_at')
                ->whereHas('lastCall', fn (Builder $query) => $query->where('user_id', $userId));

            if ($metric === 'student_followups_due') {
                $students->whereDate('next_call_followup_at', '<=', today());
            } else {
                $students->whereDate('next_call_followup_at', '>', today())
                    ->whereDate('next_call_followup_at', '<=', today()->addDays(7));
            }
        } else {
            $students->where('status', '!=', StudentStatus::Enrolled)
                ->whereDoesntHave('activeEnrollment')
                ->whereHas('enquiries', function (Builder $query) use ($userId): void {
                    $query->where('meeting_with_user_id', $userId)
                        ->whereNotNull('calling_assigned_at')
                        ->where(function (Builder $statusQuery): void {
                            $statusQuery->whereNull('latest_visit_status')
                                ->orWhereNotIn('latest_visit_status', VisitStatus::terminalValues());
                        });
                });

            if ($metric === 'followups_due') {
                $students->whereNotNull('next_call_followup_at')
                    ->whereDate('next_call_followup_at', '<=', today());
            } elseif ($metric === 'followups_upcoming') {
                $students->whereNotNull('next_call_followup_at')
                    ->whereDate('next_call_followup_at', '>', today())
                    ->whereDate('next_call_followup_at', '<=', today()->addDays(7));
            } elseif ($metric === 'waiting') {
                $now = now();
                $today = today()->toDateString();
                $students->where(function (Builder $query) use ($now, $today): void {
                    $query->where(function (Builder $inner): void {
                        $inner->whereNull('next_call_followup_at')->where('total_calls', 0);
                    })->orWhere(function (Builder $inner) use ($today): void {
                        $inner->whereNotNull('next_call_followup_at')
                            ->whereDate('next_call_followup_at', '<', $today);
                    })->orWhere(function (Builder $inner) use ($now, $today): void {
                        $inner->whereNotNull('next_call_followup_at')
                            ->whereDate('next_call_followup_at', $today)
                            ->where(function (Builder $called) use ($now, $today): void {
                                $called->whereNull('last_call_at')
                                    ->orWhereDate('last_call_at', '<', $today)
                                    ->orWhere(function (Builder $sameDay) use ($now): void {
                                        $sameDay->where('next_call_followup_at', '<=', $now)
                                            ->whereColumn('next_call_followup_at', '>=', 'last_call_at');
                                    });
                            });
                    });
                });
            }
        }

        $total = (clone $students)->count();
        $rows = (clone $students)
            ->with(['enquiries.schoolTag'])
            ->orderBy('next_call_followup_at')
            ->orderBy('name')
            ->limit($limit)
            ->get()
            ->map(function (Student $student) use ($metric, $viewer): array {
                $when = $student->next_call_followup_at?->format('d M, h:i A');

                $meta = match ($metric) {
                    'followups_due', 'student_followups_due' => $when ? 'Due '.$when : 'Due',
                    'followups_upcoming', 'student_followups_upcoming' => $when ? 'Scheduled '.$when : 'Scheduled',
                    'waiting' => $student->total_calls === 0 ? 'Not called yet' : ($when ? 'Callback '.$when : 'Waiting'),
                    default => 'On this caller’s list',
                };

                return $this->callerListRow($student, $meta, viewer: $viewer);
            })->all();

        return [
            'title' => $callerName.' · '.$labels[$metric],
            'total' => $total,
            'rows' => $rows,
        ];
    }

    /**
     * @return array{student_id: int, name: string, mobile: string, father: string, school: string, meta: string, can_view_profile: bool}
     */
    protected function callerListRow(?Student $student, string $meta, ?string $school = null, ?User $viewer = null): array
    {
        $name = trim((string) ($student?->name ?? ''));
        $canViewMobile = $viewer !== null && CrmAccess::canViewStudentMobile($viewer);
        $canViewProfile = $student !== null
            && ($viewer === null || app(BatchStaffAssignmentService::class)->canViewStudent($viewer, $student));

        return [
            'student_id' => (int) ($student?->id ?? 0),
            'name' => $name !== '' ? $name : 'Student',
            'mobile' => $canViewMobile ? (string) ($student?->mobile ?? '') : '',
            'father' => trim((string) ($student?->father_name ?? '')),
            'school' => trim($school ?? $this->schoolNameFromStudent($student)),
            'meta' => $meta,
            'can_view_profile' => $canViewProfile,
        ];
    }

    protected function schoolNameFromStudent(?Student $student): string
    {
        if ($student === null || ! $student->relationLoaded('enquiries')) {
            return '';
        }

        $enquiry = $student->enquiries->sortByDesc('id')->first();

        return (string) ($enquiry?->schoolTag?->name ?: '');
    }

    /**
     * Average minutes from calling_assigned_at to the caller's first call attempt
     * for leads first contacted during [$from, $to].
     *
     * @return array<int, int> user_id => avg_minutes
     */
    protected function speedToLeadMinutesByCaller(Carbon $from, Carbon $to, ?int $onlyUserId): array
    {
        $rows = DB::table('enquiries as e')
            ->join('student_calls as sc', function ($join): void {
                $join->on('sc.student_id', '=', 'e.student_id')
                    ->on('sc.user_id', '=', 'e.meeting_with_user_id');
            })
            ->whereNull('e.deleted_at')
            ->whereNotNull('e.calling_assigned_at')
            ->whereNotNull('e.meeting_with_user_id')
            ->when($onlyUserId, fn ($q) => $q->where('e.meeting_with_user_id', $onlyUserId))
            ->whereColumn('sc.called_at', '>=', 'e.calling_assigned_at')
            ->groupBy('e.id', 'e.meeting_with_user_id', 'e.calling_assigned_at')
            ->havingRaw('MIN(sc.called_at) BETWEEN ? AND ?', [$from->toDateTimeString(), $to->toDateTimeString()])
            ->selectRaw('e.meeting_with_user_id as user_id, e.calling_assigned_at as assigned_at, MIN(sc.called_at) as first_called_at')
            ->get();

        $buckets = [];

        foreach ($rows as $row) {
            $userId = (int) $row->user_id;
            $assignedAt = Carbon::parse($row->assigned_at);
            $firstCalledAt = Carbon::parse($row->first_called_at);
            $minutes = max(0, (int) round($assignedAt->diffInSeconds($firstCalledAt) / 60));

            $buckets[$userId][] = $minutes;
        }

        $averages = [];
        foreach ($buckets as $userId => $values) {
            $averages[$userId] = (int) round(array_sum($values) / max(1, count($values)));
        }

        return $averages;
    }

    public function formatDuration(int $seconds): string
    {
        $seconds = max(0, $seconds);

        if ($seconds < 60) {
            return $seconds.'s';
        }

        $hours = intdiv($seconds, 3600);
        $minutes = intdiv($seconds % 3600, 60);
        $remSeconds = $seconds % 60;

        if ($hours > 0) {
            return $hours.'h '.$minutes.'m';
        }

        return $remSeconds > 0 ? $minutes.'m '.$remSeconds.'s' : $minutes.'m';
    }

    public function formatSpeedToLead(?int $minutes): string
    {
        if ($minutes === null) {
            return '—';
        }

        if ($minutes < 60) {
            return $minutes.'m';
        }

        if ($minutes < 1440) {
            $h = intdiv($minutes, 60);
            $m = $minutes % 60;

            return $m > 0 ? "{$h}h {$m}m" : "{$h}h";
        }

        $d = intdiv($minutes, 1440);
        $h = intdiv($minutes % 1440, 60);

        return $h > 0 ? "{$d}d {$h}h" : "{$d}d";
    }
}
