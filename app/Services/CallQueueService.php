<?php

namespace App\Services;

use App\Enums\CallStatus;
use App\Enums\StudentStatus;
use App\Enums\VisitStatus;
use App\Filament\Pages\StudentProfilePage;
use App\Models\Enquiry;
use App\Models\Student;
use App\Models\StudentCall;
use App\Models\User;
use App\Support\CrmAccess;
use App\Support\CrmPagination;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

class CallQueueService
{
    public function __construct(
        protected CallLogService $callLog,
    ) {}

    /**
     * Leads assigned for calling that are due today, overdue, or uncalled.
     *
     * @return EloquentCollection<int, Student>
     */
    public function dueQueue(User $staff, ?int $limit = null): EloquentCollection
    {
        $limit ??= CrmPagination::PER_PAGE;

        return $this->dueQueueQuery($staff)
            ->with([
                'enquiries' => fn ($query) => $query->latest()->limit(1),
                'enquiries.course',
                'enquiries.callingAssignedBy',
                'enquiries.classTag',
                'enquiries.schoolTag',
            ])
            ->withCount([
                'calls as not_connected_attempts_count' => fn ($query) => $query->whereIn(
                    'call_status',
                    CallStatus::notConnectedValues(),
                ),
            ])
            ->limit($limit)
            ->get();
    }

    public function dueQueueCount(User $staff): int
    {
        return $this->dueQueueQuery($staff)->count();
    }

    /**
     * @return EloquentCollection<int, Student>
     */
    public function scheduledQueue(User $staff, ?int $limit = null): EloquentCollection
    {
        $limit ??= CrmPagination::PER_PAGE;

        return $this->scheduledQueueQuery($staff)
            ->with([
                'enquiries' => fn ($query) => $query->latest()->limit(1),
                'enquiries.course',
                'enquiries.callingAssignedBy',
                'enquiries.classTag',
                'enquiries.schoolTag',
            ])
            ->withCount([
                'calls as not_connected_attempts_count' => fn ($query) => $query->whereIn(
                    'call_status',
                    CallStatus::notConnectedValues(),
                ),
            ])
            ->limit($limit)
            ->get();
    }

    public function scheduledQueueCount(User $staff): int
    {
        return $this->scheduledQueueQuery($staff)->count();
    }

    /**
     * @deprecated Use dueQueue() — kept for backward compatibility in tests/widgets.
     *
     * @return EloquentCollection<int, Student>
     */
    public function todayQueue(User $staff, ?int $limit = null): EloquentCollection
    {
        return $this->dueQueue($staff, $limit);
    }

    public function todayQueueCount(User $staff): int
    {
        return $this->dueQueueCount($staff);
    }

    /**
     * Telecall lead queue: calling-assigned enquiries that are not enrolled students.
     *
     * Rare edge case: if `calling_assigned_at` was never cleared after admission, the student
     * is still intentionally excluded here — enrolled contacts use profile/case Log (service),
     * not the sales Call Queue. Re-appear only after enrollment ends and they are re-assigned.
     *
     * @return Builder<Student>
     */
    protected function assignedLeadQuery(User $staff): Builder
    {
        return Student::query()
            ->where('is_call_blocked', false)
            ->where('status', '!=', StudentStatus::Enrolled)
            ->whereDoesntHave('activeEnrollment')
            ->whereNotIn('id', $this->studentIdsExcludedByNotConnectedCap())
            ->whereHas('enquiries', function ($query) use ($staff): void {
                $query->where('meeting_with_user_id', $staff->id)
                    ->whereNotNull('calling_assigned_at')
                    ->where(function ($statusQuery): void {
                        $statusQuery->whereNull('latest_visit_status')
                            ->orWhereNotIn('latest_visit_status', VisitStatus::terminalValues());
                    });
            });
    }

    /**
     * Callable now: uncalled assigned leads, overdue callbacks, today's earlier-scheduled
     * callbacks, or same-day callbacks whose scheduled time has now arrived.
     *
     * @return Builder<Student>
     */
    protected function dueQueueQuery(User $staff): Builder
    {
        $now = now();
        $today = today();

        return $this->assignedLeadQuery($staff)
            ->where(function ($query) use ($now, $today): void {
                $query->whereNull('next_call_followup_at')
                    ->orWhere(function ($inner) use ($today): void {
                    $inner->whereNotNull('next_call_followup_at')
                        ->whereDate('next_call_followup_at', '<', $today);
                })->orWhere(function ($inner) use ($now, $today): void {
                    $inner->whereNotNull('next_call_followup_at')
                        ->whereDate('next_call_followup_at', $today)
                        ->where(function ($called) use ($now, $today): void {
                            $called->whereNull('last_call_at')
                                ->orWhereDate('last_call_at', '<', $today)
                                ->orWhere(function ($sameDay) use ($now): void {
                                    $sameDay->where('next_call_followup_at', '<=', $now)
                                        ->whereColumn('next_call_followup_at', '>=', 'last_call_at');
                                });
                        });
                });
            })
            ->orderByRaw('
                CASE
                    WHEN next_call_followup_at IS NOT NULL AND DATE(next_call_followup_at) < ? THEN 1
                    WHEN next_call_followup_at IS NOT NULL AND DATE(next_call_followup_at) = ? THEN 2
                    WHEN total_calls = 0 THEN 3
                    ELSE 4
                END
            ', [$today->toDateString(), $today->toDateString()])
            ->orderBy('next_call_followup_at')
            ->orderBy('created_at');
    }

    /**
     * Future-dated callbacks AND same-day callbacks scheduled for later today — visible for
     * planning, and automatically move to the due queue once their scheduled time arrives.
     *
     * @return Builder<Student>
     */
    protected function scheduledQueueQuery(User $staff): Builder
    {
        $now = now();
        $today = today();

        return $this->assignedLeadQuery($staff)
            ->whereNotNull('next_call_followup_at')
            ->where(function ($query) use ($now, $today): void {
                $query->whereDate('next_call_followup_at', '>', $today)
                    ->orWhere(function ($sameDayLater) use ($now, $today): void {
                        $sameDayLater->whereDate('next_call_followup_at', $today)
                            ->where('next_call_followup_at', '>', $now)
                            ->whereNotNull('last_call_at')
                            ->whereDate('last_call_at', $today)
                            ->whereColumn('next_call_followup_at', '>', 'last_call_at');
                    });
            })
            ->orderBy('next_call_followup_at')
            ->orderBy('name');
    }

    public function overdueQueueCount(User $staff): int
    {
        return $this->assignedLeadQuery($staff)
            ->whereNotNull('next_call_followup_at')
            ->whereDate('next_call_followup_at', '<', today())
            ->count();
    }

    /**
     * @return array{calls_today: int, connected_today: int, pending_followups: int, queue_count: int, overdue_count: int, scheduled_count: int}
     */
    public function todayStats(User $staff): array
    {
        $today = today();
        $dueCount = $this->dueQueueCount($staff);

        $leadCallsToday = StudentCall::query()
            ->where('user_id', $staff->id)
            ->whereDate('called_at', $today)
            ->whereNull('call_purpose')
            ->whereNull('student_case_id');

        $callsToday = (clone $leadCallsToday)->count();
        $connectedToday = (clone $leadCallsToday)
            ->where('call_status', CallStatus::Connected)
            ->count();
        $uniqueToday = (clone $leadCallsToday)
            ->distinct('student_id')
            ->count('student_id');
        $talkSecondsToday = (int) (clone $leadCallsToday)
            ->where('call_status', CallStatus::Connected)
            ->selectRaw('COALESCE(SUM(COALESCE(duration_minutes, 0) * 60 + COALESCE(duration_seconds, 0)), 0) as secs')
            ->value('secs');
        $talkLabel = $talkSecondsToday >= 3600
            ? intdiv($talkSecondsToday, 3600).'h '.intdiv($talkSecondsToday % 3600, 60).'m'
            : ($talkSecondsToday >= 60 ? intdiv($talkSecondsToday, 60).'m' : $talkSecondsToday.'s');

        return [
            'calls_today' => $callsToday,
            'unique_today' => $uniqueToday,
            'connected_today' => $connectedToday,
            'connect_rate_today' => $callsToday > 0 ? (int) round(($connectedToday / $callsToday) * 100) : 0,
            'talk_time_today' => $talkLabel,
            'pending_followups' => $dueCount,
            'queue_count' => $dueCount,
            'overdue_count' => $this->overdueQueueCount($staff),
            'scheduled_count' => $this->scheduledQueueCount($staff),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function leadPayload(Student $student): array
    {
        /** @var Enquiry|null $enquiry */
        $enquiry = $student->enquiries->first();
        $mobile = $student->dialableMobile();
        $canViewMobile = CrmAccess::canViewStudentMobile(Auth::user());
        $status = $enquiry?->latest_visit_status;
        $followUp = $student->next_call_followup_at;
        $meta = is_array($enquiry?->leadsquared_meta) ? $enquiry->leadsquared_meta : [];
        $subSource = trim((string) ($meta['contact_source'] ?? $meta['utm_source'] ?? $meta['source_campaign'] ?? ''));
        $sourceLabel = trim(implode(' · ', array_filter([
            $enquiry?->lead_source?->label(),
            $subSource !== '' ? $subSource : null,
        ])));
        $stream = filled($meta['stream'] ?? null) ? strtoupper(trim((string) $meta['stream'])) : null;
        $classVal = $enquiry?->classTag?->name ?? (filled($meta['current_class'] ?? null) ? trim((string) $meta['current_class']) : null);
        $classLabel = filled($classVal) ? \App\Support\LeadClassName::display((string) $classVal) : null;
        $city = trim((string) ($student->city ?: ($meta['city'] ?? '')));
        $contextLine = implode(' · ', array_filter([$stream, $classLabel, $city !== '' ? $city : null]));

        return [
            'id' => $student->id,
            'name' => $student->name,
            'father_name' => $student->father_name,
            'mobile_display' => $canViewMobile && $mobile
                ? '+91'.substr($mobile, -10)
                : ($mobile ? 'Hidden' : '—'),
            'mobile_raw' => $canViewMobile ? $mobile : null,
            'can_view_mobile' => $canViewMobile,
            'can_dial' => filled($mobile) && $student->isCallable() && CrmAccess::canDialStudent(Auth::user(), $student),
            'course' => $enquiry?->leadClassLabel() ?? '—',
            'source_label' => $sourceLabel !== '' ? $sourceLabel : null,
            'context_line' => $contextLine !== '' ? $contextLine : null,
            'status_label' => $status?->label() ?? 'Not Called Yet',
            'total_calls' => (int) $student->total_calls,
            'last_call_notes' => $student->last_call_notes,
            'last_call_at' => $student->last_call_at?->format('d M Y, h:i A'),
            'next_followup_at' => $followUp?->format('d M Y, h:i A'),
            'next_followup_date' => $followUp?->format('d M Y'),
            'next_followup_time' => $followUp?->format('h:i A'),
            'follow_up_queue_label' => $this->followUpQueueLabel($followUp, (int) $student->total_calls),
            'assigned_by_name' => $enquiry?->callingAssignedBy?->name,
            'assigned_at_label' => $enquiry?->calling_assigned_at?->format('d M Y, h:i A'),
            'calling_handoff_note' => $enquiry?->calling_handoff_note,
            'enquiry_summary' => filled($enquiry?->discussion_summary) ? trim((string) $enquiry->discussion_summary) : null,
            'follow_up_reason' => filled($enquiry?->follow_up_reason) ? trim((string) $enquiry->follow_up_reason) : null,
            'is_new_today' => ($enquiry?->calling_assigned_at?->isToday() ?? false) && (int) $student->total_calls === 0,
            'is_overdue' => $followUp !== null && $followUp->toDateString() < today()->toDateString(),
            'is_due_today' => $followUp !== null && $followUp->isToday() && (! $student->last_call_at?->isToday() || $followUp->lessThanOrEqualTo(now())),
            'is_scheduled_future' => $followUp !== null && ($followUp->toDateString() > today()->toDateString() || ($followUp->isToday() && $student->last_call_at?->isToday() && $followUp->isFuture())),
            'not_connected_attempts_count' => $this->callLog->failedAttemptsSinceReopen($student),
            'max_not_connected_attempts' => CallLogService::MAX_NOT_CONNECTED_ATTEMPTS,
            'profile_url' => StudentProfilePage::getUrl(['record' => $student->id]),
            'whatsapp_url' => StudentProfilePage::getUrl(['record' => $student->id, 'tab' => 'messages']),
        ];
    }

    public function followUpQueueLabel(?Carbon $followUp, int $totalCalls = 0): ?string
    {
        if ($followUp === null) {
            return $totalCalls === 0 ? 'New — not called yet' : null;
        }

        if ($followUp->toDateString() < today()->toDateString()) {
            $days = (int) $followUp->diffInDays(today());

            return $days === 1 ? 'Overdue by 1 day' : "Overdue by {$days} days";
        }

        if ($followUp->isToday()) {
            return ($followUp->isFuture() ? 'Scheduled today · ' : 'Due today · ').$followUp->format('h:i A');
        }

        $days = (int) today()->diffInDays($followUp->toDateString());

        return ($days === 1 ? 'Scheduled tomorrow' : "Scheduled in {$days} days")
            .' · '.$followUp->format('d M Y, h:i A');
    }

    /**
     * @return Collection<int, int>
     */
    protected function studentIdsExcludedByNotConnectedCap(): Collection
    {
        $candidateIds = StudentCall::query()
            ->select('student_id')
            ->whereIn('call_status', CallStatus::notConnectedValues())
            ->groupBy('student_id')
            ->havingRaw('COUNT(*) >= ?', [CallLogService::MAX_NOT_CONNECTED_ATTEMPTS])
            ->pluck('student_id');

        if ($candidateIds->isEmpty()) {
            return collect();
        }

        // Only students with a stored lead_reopened_at need a post-reopen attempt recount;
        // every other candidate already has >= MAX_NOT_CONNECTED_ATTEMPTS from the GROUP BY above.
        return Student::query()
            ->whereIn('id', $candidateIds)
            ->where('is_call_blocked', false)
            ->get(['id', 'custom_data'])
            ->filter(function (Student $student): bool {
                $reopenedAt = is_array($student->custom_data)
                    ? ($student->custom_data['lead_reopened_at'] ?? null)
                    : null;

                if (! is_string($reopenedAt) || ! filled($reopenedAt)) {
                    return true;
                }

                return $this->callLog->failedAttemptsSinceReopen($student) >= CallLogService::MAX_NOT_CONNECTED_ATTEMPTS;
            })
            ->pluck('id')
            ->values();
    }
}
