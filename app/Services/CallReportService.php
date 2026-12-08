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

        return [
            'from' => $from,
            'to' => $to,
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
     *     followup_calls: int
     * }
     */
    public function summary(array $filters, User $viewer): array
    {
        $base = $this->filteredQuery($filters, $viewer);
        $total = (clone $base)->count();
        $connected = (clone $base)->where('call_status', CallStatus::Connected)->count();
        $notConnected = (clone $base)->whereIn('call_status', CallStatus::notConnectedValues())->count();

        $breakdown = $this->newVsFollowUpBreakdown($filters, $viewer);

        return [
            'total' => $total,
            'connected' => $connected,
            'not_connected' => $notConnected,
            'new_calls' => $breakdown['new_calls'],
            'followup_calls' => $breakdown['followup_calls'],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function calls(array $filters, User $viewer, ?int $perPage = null, ?int $page = null): LengthAwarePaginator
    {
        $query = $this->filteredQuery($filters, $viewer)
            ->with(['student', 'staff', 'enquiry.course'])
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
     *     interested: int,
     *     admission_ready: int,
     *     not_interested: int
     * }>
     */
    public function callerProductivity(array $filters, User $viewer): array
    {
        $from = Carbon::parse($filters['from'])->startOfDay();
        $to = Carbon::parse($filters['to'])->endOfDay();
        $today = today()->toDateString();
        $onlyUserId = $this->canViewAllStaff($viewer) ? null : $viewer->id;

        $calls = StudentCall::query()
            ->whereBetween('called_at', [$from, $to])
            ->when($onlyUserId, fn (Builder $query) => $query->where('user_id', $onlyUserId))
            ->select('user_id')
            ->selectRaw('COUNT(*) as calls')
            ->selectRaw('SUM(CASE WHEN call_status = ? THEN 1 ELSE 0 END) as connected', [CallStatus::Connected->value])
            ->selectRaw('SUM(CASE WHEN visit_status_changed_to = ? THEN 1 ELSE 0 END) as interested', [VisitStatus::Interested->value])
            ->selectRaw('SUM(CASE WHEN visit_status_changed_to = ? THEN 1 ELSE 0 END) as admission_ready', [VisitStatus::AdmissionReady->value])
            ->selectRaw('SUM(CASE WHEN visit_status_changed_to = ? THEN 1 ELSE 0 END) as not_interested', [VisitStatus::NotInterested->value])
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
            ->where('s.is_call_blocked', false)
            ->where('s.status', '!=', StudentStatus::Enrolled->value)
            ->whereNotExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('enrollments')
                    ->whereColumn('enrollments.student_id', 's.id')
                    ->where('enrollments.is_active', true);
            })
            ->where(function ($query) use ($today): void {
                $query->where(function ($inner): void {
                    $inner->whereNull('s.next_call_followup_at')
                        ->where('s.total_calls', 0);
                })->orWhere(function ($inner) use ($today): void {
                    $inner->whereNotNull('s.next_call_followup_at')
                        ->whereDate('s.next_call_followup_at', '<', $today);
                })->orWhere(function ($inner) use ($today): void {
                    $inner->whereNotNull('s.next_call_followup_at')
                        ->whereDate('s.next_call_followup_at', $today)
                        ->where(function ($called) use ($today): void {
                            $called->whereNull('s.last_call_at')
                                ->orWhereDate('s.last_call_at', '<', $today);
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

        $latestCalls = DB::table('student_calls')
            ->select('student_id', DB::raw('MAX(id) as last_call_id'))
            ->groupBy('student_id');

        $studentFollowupsDue = DB::table('students as s')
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

        $userIds = $calls->keys()
            ->merge($assigned->keys())
            ->merge($waiting->keys())
            ->merge($followupsDue->keys())
            ->merge($studentFollowupsDue->keys())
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
            $connected = (int) ($callRow->connected ?? 0);

            $rows[] = [
                'user_id' => $userId,
                'name' => (string) ($names[$userId] ?? 'Staff'),
                'assigned' => (int) ($assigned[$userId] ?? 0),
                'waiting' => (int) ($waiting[$userId] ?? 0),
                'followups_due' => (int) ($followupsDue[$userId] ?? 0),
                'student_followups_due' => (int) ($studentFollowupsDue[$userId] ?? 0),
                'calls' => $callCount,
                'connected' => $connected,
                'connected_rate' => $callCount > 0 ? (int) round(($connected / $callCount) * 100) : 0,
                'interested' => (int) ($callRow->interested ?? 0),
                'admission_ready' => (int) ($callRow->admission_ready ?? 0),
                'not_interested' => (int) ($callRow->not_interested ?? 0),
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
            'followups_due' => 'Lead follow-ups',
            'student_followups_due' => 'Student follow-ups',
            'calls' => 'Calls',
            'connected' => 'Connected calls',
            'interested' => 'Interested',
            'admission_ready' => 'Admission ready',
            'not_interested' => 'Not interested',
        ];

        if (! isset($labels[$metric])) {
            return ['title' => '', 'total' => 0, 'rows' => []];
        }

        if ($metric === 'assigned') {
            $query = Enquiry::query()
                ->where('meeting_with_user_id', $userId)
                ->whereNotNull('calling_assigned_at')
                ->with(['student', 'schoolTag']);
            $total = (clone $query)->count();
            $rows = $query->orderByDesc('calling_assigned_at')->limit($limit)->get()->map(function (Enquiry $enquiry): array {
                return $this->callerListRow(
                    $enquiry->student,
                    'Assigned '.($enquiry->calling_assigned_at?->format('d M') ?: ''),
                    (string) ($enquiry->schoolTag?->name ?: ''),
                );
            })->all();

            return [
                'title' => $callerName.' · '.$labels[$metric],
                'total' => $total,
                'rows' => $rows,
            ];
        }

        if (in_array($metric, ['calls', 'connected', 'interested', 'admission_ready', 'not_interested'], true)) {
            $query = StudentCall::query()
                ->where('user_id', $userId)
                ->whereBetween('called_at', [$from, $to])
                ->with(['student.enquiries.schoolTag']);

            if ($metric === 'connected') {
                $query->where('call_status', CallStatus::Connected);
            } elseif ($metric === 'interested') {
                $query->where('visit_status_changed_to', VisitStatus::Interested);
            } elseif ($metric === 'admission_ready') {
                $query->where('visit_status_changed_to', VisitStatus::AdmissionReady);
            } elseif ($metric === 'not_interested') {
                $query->where('visit_status_changed_to', VisitStatus::NotInterested);
            }

            $total = (clone $query)->count();
            $rows = $query->orderByDesc('called_at')->limit($limit)->get()->map(function (StudentCall $call): array {
                return $this->callerListRow(
                    $call->student,
                    trim(($call->called_at?->format('d M, h:i A') ?: '').' · '.($call->call_status?->label() ?: '')),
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

        if ($metric === 'student_followups_due') {
            $students->whereHas('activeEnrollment')
                ->whereNotNull('next_call_followup_at')
                ->whereDate('next_call_followup_at', '<=', today())
                ->whereHas('lastCall', fn (Builder $query) => $query->where('user_id', $userId));
        } else {
            $students->where('status', '!=', StudentStatus::Enrolled)
                ->whereDoesntHave('activeEnrollment')
                ->whereHas('enquiries', function (Builder $query) use ($userId): void {
                    $query->where('meeting_with_user_id', $userId)
                        ->whereNotNull('calling_assigned_at');
                });

            if ($metric === 'followups_due') {
                $students->whereNotNull('next_call_followup_at')
                    ->whereDate('next_call_followup_at', '<=', today());
            } elseif ($metric === 'waiting') {
                $today = today()->toDateString();
                $students->where(function (Builder $query) use ($today): void {
                    $query->where(function (Builder $inner): void {
                        $inner->whereNull('next_call_followup_at')->where('total_calls', 0);
                    })->orWhere(function (Builder $inner) use ($today): void {
                        $inner->whereNotNull('next_call_followup_at')
                            ->whereDate('next_call_followup_at', '<', $today);
                    })->orWhere(function (Builder $inner) use ($today): void {
                        $inner->whereNotNull('next_call_followup_at')
                            ->whereDate('next_call_followup_at', $today)
                            ->where(function (Builder $called) use ($today): void {
                                $called->whereNull('last_call_at')
                                    ->orWhereDate('last_call_at', '<', $today);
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
            ->map(function (Student $student) use ($metric): array {
                $when = $student->next_call_followup_at?->format('d M, h:i A');

                $meta = match ($metric) {
                    'followups_due', 'student_followups_due' => $when ? 'Due '.$when : 'Due',
                    'waiting' => $student->total_calls === 0 ? 'Not called yet' : ($when ? 'Callback '.$when : 'Waiting'),
                    default => 'On this caller’s list',
                };

                return $this->callerListRow($student, $meta);
            })->all();

        return [
            'title' => $callerName.' · '.$labels[$metric],
            'total' => $total,
            'rows' => $rows,
        ];
    }

    /**
     * @return array{student_id: int, name: string, mobile: string, father: string, school: string, meta: string}
     */
    protected function callerListRow(?Student $student, string $meta, ?string $school = null): array
    {
        $name = trim((string) ($student?->name ?? ''));

        return [
            'student_id' => (int) ($student?->id ?? 0),
            'name' => $name !== '' ? $name : 'Student',
            'mobile' => (string) ($student?->mobile ?? ''),
            'father' => trim((string) ($student?->father_name ?? '')),
            'school' => trim($school ?? $this->schoolNameFromStudent($student)),
            'meta' => $meta,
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
}
