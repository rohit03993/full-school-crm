<?php

namespace App\Services;

use App\Enums\CrmPermission;
use App\Enums\VisitMeetingAssignmentStatus;
use App\Enums\VisitStatus;
use App\Models\Student;
use App\Models\User;
use App\Models\Visit;
use App\Support\CrmAccess;
use App\Support\CrmPagination;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

class FollowUpWorklistService
{
    protected const DUE_COUNT_CACHE_SECONDS = 60;

    public const LIST_LIMIT = CrmPagination::PER_PAGE;

    public function canViewAllFollowUps(User $viewer): bool
    {
        return CrmAccess::can($viewer, CrmPermission::LeadsViewAll);
    }

    public function canViewAllStudentFollowUps(User $viewer): bool
    {
        return CrmAccess::can($viewer, CrmPermission::LeadsViewAll)
            || CrmAccess::can($viewer, CrmPermission::StudentsEdit);
    }

    /**
     * Lead-only visit follow-ups due & overdue (excludes enrolled students).
     *
     * @return EloquentCollection<int, Visit>
     */
    public function dueLeadVisits(User $viewer, int $limit = self::LIST_LIMIT): EloquentCollection
    {
        return $this->leadVisitBaseQuery($viewer)
            ->whereDate('next_follow_up_date', '<=', today())
            ->orderBy('next_follow_up_date')
            ->limit($limit)
            ->get();
    }

    public function dueLeadVisitsCount(User $viewer): int
    {
        return $this->leadVisitCountQuery($viewer)
            ->whereDate('next_follow_up_date', '<=', today())
            ->count();
    }

    /**
     * Lead-only visit follow-ups upcoming in next N days (excludes enrolled students).
     *
     * @return EloquentCollection<int, Visit>
     */
    public function upcomingLeadVisits(User $viewer, int $days = 7, int $limit = self::LIST_LIMIT): EloquentCollection
    {
        $until = today()->addDays($days);

        return $this->leadVisitBaseQuery($viewer)
            ->whereDate('next_follow_up_date', '>', today())
            ->whereDate('next_follow_up_date', '<=', $until)
            ->orderBy('next_follow_up_date')
            ->limit($limit)
            ->get();
    }

    public function upcomingLeadVisitsCount(User $viewer, int $days = 7): int
    {
        $until = today()->addDays($days);

        return $this->leadVisitCountQuery($viewer)
            ->whereDate('next_follow_up_date', '>', today())
            ->whereDate('next_follow_up_date', '<=', $until)
            ->count();
    }

    /**
     * Enrolled-student visit follow-ups due & overdue (excludes non-enrolled leads).
     *
     * @return EloquentCollection<int, Visit>
     */
    public function dueEnrolledVisits(User $viewer, int $limit = self::LIST_LIMIT): EloquentCollection
    {
        return $this->enrolledVisitBaseQuery($viewer)
            ->whereDate('next_follow_up_date', '<=', today())
            ->orderBy('next_follow_up_date')
            ->limit($limit)
            ->get();
    }

    public function dueEnrolledVisitsCount(User $viewer): int
    {
        return $this->enrolledVisitCountQuery($viewer)
            ->whereDate('next_follow_up_date', '<=', today())
            ->count();
    }

    /**
     * Enrolled-student visit follow-ups upcoming in next N days.
     *
     * @return EloquentCollection<int, Visit>
     */
    public function upcomingEnrolledVisits(User $viewer, int $days = 7, int $limit = self::LIST_LIMIT): EloquentCollection
    {
        $until = today()->addDays($days);

        return $this->enrolledVisitBaseQuery($viewer)
            ->whereDate('next_follow_up_date', '>', today())
            ->whereDate('next_follow_up_date', '<=', $until)
            ->orderBy('next_follow_up_date')
            ->limit($limit)
            ->get();
    }

    public function upcomingEnrolledVisitsCount(User $viewer, int $days = 7): int
    {
        $until = today()->addDays($days);

        return $this->enrolledVisitCountQuery($viewer)
            ->whereDate('next_follow_up_date', '>', today())
            ->whereDate('next_follow_up_date', '<=', $until)
            ->count();
    }

    /**
     * @return EloquentCollection<int, Visit>
     */
    public function dueAndOverdue(User $viewer, int $limit = self::LIST_LIMIT): EloquentCollection
    {
        return $this->visitBaseQuery($viewer)
            ->whereDate('next_follow_up_date', '<=', today())
            ->orderBy('next_follow_up_date')
            ->limit($limit)
            ->get();
    }

    public function dueAndOverdueCount(User $viewer): int
    {
        return $this->visitCountQuery($viewer)
            ->whereDate('next_follow_up_date', '<=', today())
            ->count();
    }

    /**
     * @return EloquentCollection<int, Visit>
     */
    public function upcoming(User $viewer, int $days = 7, int $limit = self::LIST_LIMIT): EloquentCollection
    {
        $until = today()->addDays($days);

        return $this->visitBaseQuery($viewer)
            ->whereDate('next_follow_up_date', '>', today())
            ->whereDate('next_follow_up_date', '<=', $until)
            ->orderBy('next_follow_up_date')
            ->limit($limit)
            ->get();
    }

    /**
     * @return EloquentCollection<int, Student>
     */
    public function dueCallFollowUps(User $viewer, int $limit = self::LIST_LIMIT): EloquentCollection
    {
        return $this->applyDueCallFollowUpWindow($this->callFollowUpBaseQuery($viewer))
            ->orderBy('next_call_followup_at')
            ->limit($limit)
            ->get();
    }

    /**
     * @return EloquentCollection<int, Student>
     */
    public function upcomingCallFollowUps(User $viewer, int $days = 7, int $limit = self::LIST_LIMIT): EloquentCollection
    {
        return $this->applyUpcomingCallFollowUpWindow($this->callFollowUpBaseQuery($viewer), $days)
            ->orderBy('next_call_followup_at')
            ->limit($limit)
            ->get();
    }

    public function upcomingVisitsCount(User $viewer, int $days = 7): int
    {
        $until = today()->addDays($days);

        return $this->visitCountQuery($viewer)
            ->whereDate('next_follow_up_date', '>', today())
            ->whereDate('next_follow_up_date', '<=', $until)
            ->count();
    }

    public function upcomingCallFollowUpsCount(User $viewer, int $days = 7): int
    {
        return $this->applyUpcomingCallFollowUpWindow($this->callFollowUpCountQuery($viewer), $days)
            ->count();
    }

    public function dueCount(User $viewer): int
    {
        return $this->visitCountQuery($viewer)
            ->whereDate('next_follow_up_date', '<=', today())
            ->count();
    }

    public function dueCallFollowUpCount(User $viewer): int
    {
        return $this->applyDueCallFollowUpWindow($this->callFollowUpCountQuery($viewer))
            ->count();
    }

    /**
     * @return EloquentCollection<int, Student>
     */
    public function dueEnrolledCallFollowUps(User $viewer, int $limit = self::LIST_LIMIT): EloquentCollection
    {
        return $this->applyEnrolledCallWindow($this->enrolledCallFollowUpBaseQuery($viewer), $viewer, 'due')
            ->orderByRaw('COALESCE(next_call_followup_at, updated_at)')
            ->limit($limit)
            ->get();
    }

    /**
     * @return EloquentCollection<int, Student>
     */
    public function upcomingEnrolledCallFollowUps(User $viewer, int $days = 7, int $limit = self::LIST_LIMIT): EloquentCollection
    {
        return $this->applyEnrolledCallWindow($this->enrolledCallFollowUpBaseQuery($viewer), $viewer, 'upcoming', $days)
            ->orderByRaw('COALESCE(next_call_followup_at, updated_at)')
            ->limit($limit)
            ->get();
    }

    public function dueEnrolledCallFollowUpCount(User $viewer): int
    {
        return $this->applyEnrolledCallWindow($this->enrolledCallFollowUpCountQuery($viewer), $viewer, 'due')
            ->count();
    }

    public function upcomingEnrolledCallFollowUpsCount(User $viewer, int $days = 7): int
    {
        return $this->applyEnrolledCallWindow($this->enrolledCallFollowUpCountQuery($viewer), $viewer, 'upcoming', $days)
            ->count();
    }

    /**
     * @param  Builder<Student>  $query
     * @return Builder<Student>
     */
    protected function applyEnrolledCallWindow(Builder $query, User $viewer, string $window, int $days = 7): Builder
    {
        $today = today();
        $until = today()->addDays($days);
        $viewAll = $this->canViewAllStudentFollowUps($viewer);

        $matchDate = static function (Builder $q, string $column) use ($window, $today, $until): void {
            if ($window === 'due') {
                $q->whereDate($column, '<=', $today);
            } else {
                $q->whereDate($column, '>', $today)->whereDate($column, '<=', $until);
            }
        };

        return $query->where(function (Builder $outer) use ($viewer, $viewAll, $matchDate): void {
            $outer->whereHas('calls', function (Builder $c) use ($viewer, $viewAll, $matchDate): void {
                $c->whereNotNull('next_followup_at')
                    ->whereNull('followup_resolved_at');
                if (! $viewAll) {
                    $c->where('user_id', $viewer->id);
                }
                $matchDate($c, 'next_followup_at');
            })->orWhere(function (Builder $legacy) use ($matchDate): void {
                $legacy->whereNotNull('next_call_followup_at')
                    ->whereDoesntHave('calls', function (Builder $c): void {
                        $c->whereNotNull('next_followup_at')
                            ->whereNull('followup_resolved_at');
                    });
                $matchDate($legacy, 'next_call_followup_at');
            });
        });
    }

    public function leadDueCount(User $viewer): int
    {
        $cacheKey = $this->dueCountCacheKey($viewer, 'leads');

        return Cache::remember($cacheKey, self::DUE_COUNT_CACHE_SECONDS, function () use ($viewer): int {
            return $this->dueLeadVisitsCount($viewer)
                + $this->dueCallFollowUpCount($viewer);
        });
    }

    public function studentDueCount(User $viewer): int
    {
        $cacheKey = $this->dueCountCacheKey($viewer, 'students');

        return Cache::remember($cacheKey, self::DUE_COUNT_CACHE_SECONDS, function () use ($viewer): int {
            return $this->dueEnrolledVisitsCount($viewer)
                + $this->dueEnrolledCallFollowUpCount($viewer);
        });
    }

    public function totalDueCount(User $viewer): int
    {
        $cacheKey = $this->dueCountCacheKey($viewer, 'all');

        return Cache::remember($cacheKey, self::DUE_COUNT_CACHE_SECONDS, function () use ($viewer): int {
            return $this->dueCount($viewer)
                + $this->dueCallFollowUpCount($viewer)
                + $this->dueEnrolledCallFollowUpCount($viewer);
        });
    }

    public static function flushDueCountCache(): void
    {
        Cache::increment('crm.followups.cache_version');
    }

    public function callFollowUpAssigneeName(Student $student): ?string
    {
        $enquiry = $student->enquiries->first();

        if ($enquiry?->calling_assigned_at && $enquiry->meetingWith) {
            return $enquiry->meetingWith->name;
        }

        return $student->lastCall?->staff?->name;
    }

    /**
     * @return Builder<Visit>
     */
    protected function visitCountQuery(User $viewer): Builder
    {
        $query = Visit::query()
            ->inPerson()
            ->whereNotNull('next_follow_up_date');

        return $this->scopeVisitsForViewer($query, $viewer);
    }

    /**
     * @return Builder<Visit>
     */
    protected function visitBaseQuery(User $viewer): Builder
    {
        return $this->visitCountQuery($viewer)
            ->with(['student', 'enquiry.course', 'enquiry.classTag', 'staff', 'enquiry.meetingWith']);
    }

    /**
     * @return Builder<Visit>
     */
    protected function leadVisitCountQuery(User $viewer): Builder
    {
        return $this->visitCountQuery($viewer)
            ->whereHas('student', function (Builder $student): void {
                $student->where('is_call_blocked', false)
                    ->whereDoesntHave('activeEnrollment');
            })
            ->where(function (Builder $openEnquiry): void {
                $openEnquiry->whereNull('enquiry_id')
                    ->orWhereHas('enquiry', function (Builder $e): void {
                        $e->whereNull('latest_visit_status')
                            ->orWhereNotIn('latest_visit_status', array_merge(VisitStatus::closedValues(), [VisitStatus::Joined->value]));
                    });
            });
    }

    /**
     * @return Builder<Visit>
     */
    protected function leadVisitBaseQuery(User $viewer): Builder
    {
        return $this->leadVisitCountQuery($viewer)
            ->with(['student', 'enquiry.course', 'enquiry.classTag', 'staff', 'enquiry.meetingWith']);
    }

    /**
     * @return Builder<Visit>
     */
    protected function enrolledVisitCountQuery(User $viewer): Builder
    {
        $query = Visit::query()
            ->inPerson()
            ->whereNotNull('next_follow_up_date')
            ->whereHas('student', fn (Builder $student): Builder => $student->whereHas('activeEnrollment'));

        if ($this->canViewAllStudentFollowUps($viewer)) {
            return $query;
        }

        return $this->scopeVisitsForViewer($query, $viewer);
    }

    /**
     * @return Builder<Visit>
     */
    protected function enrolledVisitBaseQuery(User $viewer): Builder
    {
        return $this->enrolledVisitCountQuery($viewer)
            ->with(['student.activeEnrollment.course', 'enquiry.course', 'staff', 'enquiry.meetingWith']);
    }

    /**
     * @return Builder<Student>
     */
    protected function callFollowUpCountQuery(User $viewer): Builder
    {
        $query = Student::query()
            ->where('is_call_blocked', false)
            ->whereNotNull('next_call_followup_at')
            ->whereDoesntHave('activeEnrollment')
            ->where(function (Builder $open): void {
                $open->whereDoesntHave('enquiries')
                    ->orWhereHas('enquiries', function (Builder $e): void {
                        $e->whereNull('latest_visit_status')
                            ->orWhereNotIn('latest_visit_status', VisitStatus::terminalValues());
                    });
            });

        return $this->scopeCallFollowUpsForViewer($query, $viewer);
    }

    /**
     * Matches CallQueueService due semantics: overdue, scheduled earlier for today,
     * or same-day callbacks whose scheduled time has now arrived.
     *
     * @param  Builder<Student>  $query
     * @return Builder<Student>
     */
    protected function applyDueCallFollowUpWindow(Builder $query): Builder
    {
        $now = now();
        $today = today();

        return $query->where(function (Builder $due) use ($now, $today): void {
            $due->whereDate('next_call_followup_at', '<', $today)
                ->orWhere(function (Builder $todayWindow) use ($now, $today): void {
                    $todayWindow->whereDate('next_call_followup_at', $today)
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

    /**
     * Upcoming callbacks: future dates within $days OR same-day callbacks scheduled for later today.
     *
     * @param  Builder<Student>  $query
     * @return Builder<Student>
     */
    protected function applyUpcomingCallFollowUpWindow(Builder $query, int $days = 7): Builder
    {
        $now = now();
        $today = today();
        $until = today()->addDays($days);

        return $query->where(function (Builder $upcoming) use ($now, $today, $until): void {
            $upcoming->where(function (Builder $future) use ($today, $until): void {
                $future->whereDate('next_call_followup_at', '>', $today)
                    ->whereDate('next_call_followup_at', '<=', $until);
            })->orWhere(function (Builder $laterToday) use ($now, $today): void {
                $laterToday->whereDate('next_call_followup_at', $today)
                    ->where('next_call_followup_at', '>', $now)
                    ->whereNotNull('last_call_at')
                    ->whereDate('last_call_at', $today)
                    ->whereColumn('next_call_followup_at', '>', 'last_call_at');
            });
        });
    }

    /**
     * @return Builder<Student>
     */
    protected function callFollowUpBaseQuery(User $viewer): Builder
    {
        return $this->callFollowUpCountQuery($viewer)
            ->with([
                'lastCall.staff',
                'enquiries' => fn ($query) => $query->latest()->limit(1),
                'enquiries.course',
                'enquiries.classTag',
                'enquiries.meetingWith',
            ]);
    }

    /**
     * @return Builder<Student>
     */
    protected function enrolledCallFollowUpCountQuery(User $viewer): Builder
    {
        $query = Student::query()
            ->where('is_call_blocked', false)
            ->whereHas('activeEnrollment');

        if ($this->canViewAllStudentFollowUps($viewer)) {
            return $query->where(function (Builder $q): void {
                $q->whereNotNull('next_call_followup_at')
                    ->orWhereHas('calls', function (Builder $c): void {
                        $c->whereNotNull('next_followup_at')
                            ->whereNull('followup_resolved_at');
                    });
            });
        }

        return $query->where(function (Builder $q) use ($viewer): void {
            $q->whereHas('calls', function (Builder $c) use ($viewer): void {
                $c->where('user_id', $viewer->id)
                    ->whereNotNull('next_followup_at')
                    ->whereNull('followup_resolved_at');
            })->orWhere(function (Builder $legacy) use ($viewer): void {
                $legacy->whereNotNull('next_call_followup_at')
                    ->whereDoesntHave('calls', function (Builder $c): void {
                        $c->whereNotNull('next_followup_at')
                            ->whereNull('followup_resolved_at');
                    })
                    ->where(function (Builder $owner) use ($viewer): void {
                        $owner->whereHas('lastCall', fn (Builder $callQuery) => $callQuery->where('user_id', $viewer->id))
                            ->orWhereDoesntHave('lastCall');
                    });
            });
        });
    }

    /**
     * @return Builder<Student>
     */
    protected function enrolledCallFollowUpBaseQuery(User $viewer): Builder
    {
        return $this->enrolledCallFollowUpCountQuery($viewer)
            ->with([
                'lastCall.staff',
                'activeEnrollment.course',
                'enquiries' => fn ($query) => $query->latest()->limit(1),
                'enquiries.course',
            ]);
    }

    /**
     * @param  Builder<Visit>  $query
     * @return Builder<Visit>
     */
    protected function scopeVisitsForViewer(Builder $query, User $viewer): Builder
    {
        if ($this->canViewAllFollowUps($viewer)) {
            return $query;
        }

        return $query->where(function (Builder $inner) use ($viewer): void {
            $inner->where('staff_user_id', $viewer->id)
                ->orWhereHas('enquiry', fn (Builder $enquiryQuery) => $enquiryQuery
                    ->where('meeting_with_user_id', $viewer->id))
                ->orWhereHas('student.visitMeetingAssignments', fn (Builder $assignmentQuery) => $assignmentQuery
                    ->where('assigned_to_user_id', $viewer->id)
                    ->where('status', VisitMeetingAssignmentStatus::Open));
        });
    }

    /**
     * @param  Builder<Student>  $query
     * @return Builder<Student>
     */
    protected function scopeCallFollowUpsForViewer(Builder $query, User $viewer): Builder
    {
        if ($this->canViewAllFollowUps($viewer)) {
            return $query;
        }

        return $query->whereHas('enquiries', function (Builder $enquiryQuery) use ($viewer): void {
            $enquiryQuery->where('meeting_with_user_id', $viewer->id)
                ->whereNotNull('calling_assigned_at');
        });
    }

    protected function dueCountCacheKey(User $viewer, string $bucket = 'all'): string
    {
        $scope = $this->canViewAllFollowUps($viewer) ? 'all' : 'staff.'.$viewer->id;
        $version = (int) Cache::get('crm.followups.cache_version', 1);

        return "crm.followups.{$bucket}.v{$version}.{$scope}";
    }

    public function followUpStatusLabel(Carbon $date): string
    {
        if ($date->isToday()) {
            return 'Due today';
        }

        if ($date->isPast()) {
            $days = (int) $date->diffInDays(today());

            return $days === 1 ? '1 day overdue' : "{$days} days overdue";
        }

        $days = (int) today()->diffInDays($date);

        return $days === 1 ? 'Due tomorrow' : "Due in {$days} days";
    }
}
