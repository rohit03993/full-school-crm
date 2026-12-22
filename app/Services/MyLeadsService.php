<?php

namespace App\Services;

use App\Enums\CallStatus;
use App\Enums\LeadSource;
use App\Enums\VisitStatus;
use App\Models\Enquiry;
use App\Models\Student;
use App\Models\User;
use App\Support\CrmPagination;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;

class MyLeadsService
{
    protected const STATS_CACHE_SECONDS = 60;

    /**
     * Admin-assigned calling list (active open leads only — excludes closed/lost,
     * call-blocked, and actively enrolled students so callers see true pending workload).
     *
     * @return Builder<Enquiry>
     */
    public function countBaseQuery(User $staff): Builder
    {
        return Enquiry::query()
            ->where('meeting_with_user_id', $staff->id)
            ->whereNotNull('calling_assigned_at')
            ->where(function (Builder $inner): void {
                $inner->whereNull('latest_visit_status')
                    ->orWhereNotIn('latest_visit_status', VisitStatus::terminalValues());
            })
            ->whereHas('student', function (Builder $student): void {
                $student->where('is_call_blocked', false)
                    ->whereDoesntHave('activeEnrollment');
            });
    }

    /**
     * Closed / lost or enrolled leads that were previously assigned to this caller.
     *
     * @return Builder<Enquiry>
     */
    public function closedCountBaseQuery(User $staff): Builder
    {
        return Enquiry::query()
            ->where('meeting_with_user_id', $staff->id)
            ->whereNotNull('calling_assigned_at')
            ->where(function (Builder $inner): void {
                $inner->whereIn('latest_visit_status', array_merge(VisitStatus::closedValues(), [VisitStatus::Joined->value]))
                    ->orWhereHas('student', function (Builder $student): void {
                        $student->where('is_call_blocked', true)
                            ->orWhereHas('activeEnrollment');
                    });
            });
    }

    /**
     * @return Builder<Enquiry>
     */
    public function baseQuery(User $staff): Builder
    {
        return $this->countBaseQuery($staff)
            ->with([
                'student' => fn ($q) => $q->with('lastCall.staff')->withCount([
                    'calls as not_connected_attempts_count' => fn ($c) => $c->whereIn(
                        'call_status',
                        CallStatus::notConnectedValues(),
                    ),
                ]),
                'course',
                'classTag',
                'schoolTag',
                'meetingWith',
                'callingAssignedBy',
            ]);
    }

    /**
     * @return Builder<Enquiry>
     */
    public function closedBaseQuery(User $staff): Builder
    {
        return $this->closedCountBaseQuery($staff)
            ->with(['student.lastCall.staff', 'student.activeEnrollment', 'course', 'classTag', 'schoolTag', 'meetingWith', 'callingAssignedBy']);
    }

    /**
     * @return LengthAwarePaginator<int, Enquiry>
     */
    public function paginateLeads(
        User $staff,
        ?string $search = null,
        ?string $calledFilter = 'all',
        ?int $perPage = null,
        ?int $page = null,
    ): LengthAwarePaginator {
        $base = $calledFilter === 'closed'
            ? $this->closedBaseQuery($staff)
            : $this->baseQuery($staff);

        $query = $this->applyLeadFilters($base, $search, $calledFilter);

        return $query
            ->orderByDesc('calling_assigned_at')
            ->orderByDesc('created_at')
            ->paginate(
                $perPage ?? CrmPagination::PER_PAGE,
                ['*'],
                'page',
                $page,
            );
    }

    /**
     * @return Builder<Enquiry>
     */
    protected function applyLeadFilters(Builder $query, ?string $search, ?string $calledFilter): Builder
    {
        if (filled($search)) {
            $term = trim($search);
            $digits = preg_replace('/\D/', '', $term) ?? '';
            $query->where(function (Builder $inner) use ($term, $digits): void {
                $inner->where('enquiry_number', 'like', '%'.strtoupper($term).'%')
                    ->orWhereHas('student', function (Builder $studentQuery) use ($term, $digits): void {
                        $studentQuery->where('name', 'like', '%'.$term.'%')
                            ->orWhere('father_name', 'like', '%'.$term.'%');

                        if ($digits !== '') {
                            $studentQuery->orWhere('mobile', 'like', '%'.$digits.'%');
                        }
                    });
            });
        }

        if ($calledFilter === 'uncalled') {
            $query->whereHas('student', fn (Builder $studentQuery) => $studentQuery->where('total_calls', 0));
        } elseif ($calledFilter === 'called') {
            $query->whereHas('student', fn (Builder $studentQuery) => $studentQuery->where('total_calls', '>', 0));
        }

        return $query;
    }

    /**
     * @return Collection<int, Enquiry>
     */
    public function leads(User $staff, ?string $search = null, ?string $calledFilter = 'all'): Collection
    {
        $base = $calledFilter === 'closed'
            ? $this->closedBaseQuery($staff)
            : $this->baseQuery($staff);

        return $this->applyLeadFilters($base, $search, $calledFilter)
            ->orderByDesc('calling_assigned_at')
            ->orderByDesc('created_at')
            ->limit(500)
            ->get();
    }

    /**
     * @return array{total: int, uncalled: int, called: int, due_call_followups: int, closed: int}
     */
    public function stats(User $staff): array
    {
        return Cache::remember(
            $this->statsCacheKey($staff->id),
            self::STATS_CACHE_SECONDS,
            fn (): array => $this->computeStats($staff),
        );
    }

    /**
     * @return array{total: int, uncalled: int, called: int, due_call_followups: int, closed: int}
     */
    protected function computeStats(User $staff): array
    {
        $base = $this->countBaseQuery($staff);
        $now = now();
        $today = today();

        return [
            'total' => (clone $base)->count(),
            'uncalled' => (clone $base)->whereHas('student', fn (Builder $q) => $q->where('total_calls', 0))->count(),
            'called' => (clone $base)->whereHas('student', fn (Builder $q) => $q->where('total_calls', '>', 0))->count(),
            'due_call_followups' => (clone $base)->whereHas('student', function (Builder $q) use ($now, $today): void {
                $q->where('is_call_blocked', false)
                    ->where(function (Builder $inner) use ($now, $today): void {
                        $inner->where(function (Builder $uncalled): void {
                            $uncalled->whereNull('next_call_followup_at')
                                ->where('total_calls', 0);
                        })->orWhereDate('next_call_followup_at', '<', $today)
                            ->orWhere(function (Builder $dueToday) use ($now, $today): void {
                                $dueToday->whereDate('next_call_followup_at', $today)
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
            })->count(),
            'closed' => $this->closedCountBaseQuery($staff)->count(),
        ];
    }

    public static function flushStatsCache(?int $staffUserId = null): void
    {
        if ($staffUserId !== null) {
            Cache::forget((new self)->statsCacheKey($staffUserId));

            return;
        }
    }

    protected function statsCacheKey(int $staffUserId): string
    {
        return "crm.my_leads.stats.v2.{$staffUserId}";
    }
}
