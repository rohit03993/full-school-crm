<?php

namespace App\Services;

use App\Enums\CallDirection;
use App\Enums\CallStatus;
use App\Enums\EnrolledCallPurpose;
use App\Enums\LostReason;
use App\Enums\VisitStatus;
use App\Enums\WhoAnswered;
use App\Models\Enquiry;
use App\Models\Student;
use App\Models\StudentCall;
use App\Models\User;
use App\Support\CrmAccess;
use App\Support\CrmCacheInvalidator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class CallLogService
{
    public const MAX_NOT_CONNECTED_ATTEMPTS = 5;

    /**
     * @var list<VisitStatus>
     */
    public const FOLLOWUP_VISIT_STATUSES = [
        VisitStatus::Interested,
        VisitStatus::FollowUpRequired,
        VisitStatus::VisitScheduled,
        VisitStatus::AdmissionReady,
    ];

    /**
     * @var list<VisitStatus>
     */
    public const TERMINAL_VISIT_STATUSES = [
        VisitStatus::NotInterested,
        VisitStatus::Unreachable,
        VisitStatus::Joined,
    ];

    public function __construct(
        protected AuditService $audit,
        protected PostCallWhatsAppService $postCallWhatsApp,
    ) {}

    /**
     * Lead / enquiry telecall path (visit status + queue follow-up).
     */
    public function isLeadCallContext(Student $student): bool
    {
        return ! $this->isEnrolledCallContext($student);
    }

    /**
     * Enrolled student service call (no lead pipeline side effects).
     */
    public function isEnrolledCallContext(Student $student): bool
    {
        $student->loadMissing('activeEnrollment');

        if ($student->activeEnrollment !== null) {
            return true;
        }

        return $student->status === \App\Enums\StudentStatus::Enrolled;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function log(Student $student, User $staff, array $data): StudentCall
    {
        if (CrmAccess::isLeadsOnlyCounsellor($staff)
            && ! app(BatchStaffAssignmentService::class)->canViewStudent($staff, $student)) {
            throw ValidationException::withMessages([
                'student' => 'You can only log calls for leads or meetings assigned to you.',
            ]);
        }

        if ($this->isEnrolledCallContext($student)) {
            return $this->logForEnrolledStudent($student, $staff, $data);
        }

        return $this->logLeadCall($student, $staff, $data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function logForEnrolledStudent(Student $student, User $staff, array $data): StudentCall
    {
        $connected = (bool) ($data['call_connected'] ?? false);
        $direction = CallDirection::tryFrom((string) ($data['call_direction'] ?? 'outgoing'))
            ?? CallDirection::Outgoing;

        $rules = [
            'call_connected' => 'required|boolean',
            'call_direction' => 'nullable|in:outgoing,incoming',
            'duration_minutes' => 'nullable|integer|min:0|max:600',
            'duration_seconds' => 'nullable|integer|min:0|max:59',
            'call_purpose' => 'required|in:'.implode(',', array_column(EnrolledCallPurpose::cases(), 'value')),
        ];

        if ($connected) {
            $rules['who_answered'] = 'required|in:'.implode(',', array_keys(WhoAnswered::options()));
            $rules['call_notes'] = 'required|string|min:10|max:2000';
        } else {
            $rules['call_status'] = 'required|in:'.implode(',', array_column(CallStatus::cases(), 'value'));
            $rules['call_notes'] = 'nullable|string|max:2000';
        }

        $validated = Validator::make($data, $rules, [
            'call_notes.required' => 'Please add call notes (at least 10 characters) when the call connected.',
            'call_notes.min' => 'Call notes must be at least 10 characters when connected.',
            'call_purpose.required' => 'Please select the call purpose / outcome.',
        ])->validate();

        $callStatus = $connected
            ? CallStatus::Connected
            : CallStatus::from($validated['call_status']);

        $purpose = EnrolledCallPurpose::from($validated['call_purpose']);

        if (filled($data['next_followup_at'] ?? null)) {
            Validator::make($data, [
                'next_followup_at' => 'date|after:now',
            ], [], ['next_followup_at' => 'next follow-up'])->validate();
        }

        $nextFollowup = $this->enrolledNextFollowup($data);

        // Purpose is the tag — no separate quick-tag selection for enrolled service calls.
        $tags = $purpose !== null ? [$purpose->value] : [];

        if ($student->is_call_blocked) {
            throw ValidationException::withMessages([
                'student' => 'This number is blocked from calling after repeated failed attempts.',
            ]);
        }

        $call = DB::transaction(function () use ($student, $staff, $validated, $connected, $direction, $callStatus, $purpose, $tags, $nextFollowup): StudentCall {
            $lockedStudent = Student::query()->whereKey($student->id)->lockForUpdate()->firstOrFail();

            $call = StudentCall::query()->create([
                'student_id' => $lockedStudent->id,
                'enquiry_id' => null,
                'user_id' => $staff->id,
                'call_status' => $callStatus,
                'call_direction' => $direction,
                'who_answered' => $connected ? WhoAnswered::from($validated['who_answered']) : null,
                'duration_minutes' => (int) ($validated['duration_minutes'] ?? 0),
                'duration_seconds' => (int) ($validated['duration_seconds'] ?? 0),
                'call_notes' => $validated['call_notes'] ?? null,
                'tags' => $tags,
                'call_purpose' => $purpose?->value,
                'visit_status_changed_to' => null,
                'next_followup_at' => $nextFollowup,
                'called_at' => now(),
            ]);

            $lockedStudent->total_calls = (int) $lockedStudent->total_calls + 1;
            $lockedStudent->last_call_at = $call->called_at;
            $lockedStudent->last_call_status = $call->call_status;
            $lockedStudent->last_call_notes = filled($call->call_notes) ? $call->call_notes : $lockedStudent->last_call_notes;
            if ($nextFollowup !== null || $connected) {
                $lockedStudent->next_call_followup_at = $nextFollowup;
            }
            $lockedStudent->save();

            if ($connected || $nextFollowup !== null) {
                StudentCall::query()
                    ->where('student_id', $lockedStudent->id)
                    ->where('user_id', $staff->id)
                    ->where('id', '!=', $call->id)
                    ->whereNotNull('next_followup_at')
                    ->whereNull('followup_resolved_at')
                    ->update(['followup_resolved_at' => now()]);
            }

            $this->audit->log(
                action: 'Enrolled Student Call Logged',
                auditable: $call,
                newValues: [
                    'student_id' => $lockedStudent->id,
                    'call_status' => $callStatus->value,
                    'call_purpose' => $purpose?->value,
                    'staff_user_id' => $staff->id,
                ],
                user: $staff,
            );

            return $call->load(['staff']);
        });

        CrmCacheInvalidator::afterCallLogged($staff->id);

        return $call;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function enrolledNextFollowup(array $data): ?Carbon {
        if (filled($data['next_followup_at'] ?? null)) {
            return Carbon::parse($data['next_followup_at']);
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function logLeadCall(Student $student, User $staff, array $data): StudentCall
    {
        $connected = (bool) ($data['call_connected'] ?? false);
        $direction = CallDirection::tryFrom((string) ($data['call_direction'] ?? 'outgoing'))
            ?? CallDirection::Outgoing;

        $rules = [
            'call_connected' => 'required|boolean',
            'call_direction' => 'nullable|in:outgoing,incoming',
            'duration_minutes' => 'nullable|integer|min:0|max:600',
            'duration_seconds' => 'nullable|integer|min:0|max:59',
            'tags' => 'nullable|array',
            'tags.*' => 'string|max:50',
            'lost_reason' => 'nullable|in:'.implode(',', array_column(LostReason::cases(), 'value')),
            'next_followup_at' => 'nullable|date',
        ];

        if ($connected) {
            $rules['who_answered'] = 'required|in:'.implode(',', array_keys(WhoAnswered::options()));
            $rules['visit_status'] = 'required|in:'.implode(',', array_column(VisitStatus::cases(), 'value'));
            $rules['call_notes'] = 'required|string|min:10|max:2000';
        } else {
            $rules['call_status'] = 'required|in:'.implode(',', array_column(CallStatus::cases(), 'value'));
            $rules['call_notes'] = 'nullable|string|max:2000';
        }

        $validated = Validator::make($data, $rules, [
            'call_notes.required' => 'Please add call notes (at least 10 characters) when the call connected.',
            'call_notes.min' => 'Call notes must be at least 10 characters when connected.',
        ])->validate();

        $callStatus = $connected
            ? CallStatus::Connected
            : CallStatus::from($validated['call_status']);

        $visitStatus = $connected
            ? VisitStatus::from($validated['visit_status'])
            : ($callStatus === CallStatus::WrongNumber ? VisitStatus::NotInterested : null);

        $lostReason = $visitStatus === VisitStatus::NotInterested
            ? (filled($validated['lost_reason'] ?? null)
                ? LostReason::from($validated['lost_reason'])
                : ($callStatus === CallStatus::WrongNumber ? LostReason::WrongEnquiry : null))
            : null;

        if ($student->is_call_blocked) {
            throw ValidationException::withMessages([
                'student' => 'This number is blocked from calling after repeated failed attempts.',
            ]);
        }

        $call = DB::transaction(function () use ($student, $staff, $validated, $connected, $direction, $callStatus, $visitStatus, $lostReason): StudentCall {
            $lockedStudent = Student::query()->whereKey($student->id)->lockForUpdate()->firstOrFail();
            $enquiry = $this->resolveEnquiry($lockedStudent, $staff);

            $hitsNotConnectedCap = ! $connected
                && $this->willHitNotConnectedCap($lockedStudent, $callStatus, includingCurrentAttempt: true);

            if ($hitsNotConnectedCap && $visitStatus === null) {
                $visitStatus = VisitStatus::Unreachable;
            }

            if ($visitStatus && in_array($visitStatus, self::TERMINAL_VISIT_STATUSES, true)) {
                $validated['next_followup_at'] = null;
            } elseif ($this->requiresFollowUpDate($connected, $visitStatus, $callStatus, $lockedStudent)) {
                Validator::make($validated, [
                    'next_followup_at' => 'required|date|after:now',
                ], [], ['next_followup_at' => 'follow-up date'])->validate();
            } elseif (filled($validated['next_followup_at'] ?? null)) {
                Validator::make($validated, [
                    'next_followup_at' => 'date|after:now',
                ], [], ['next_followup_at' => 'follow-up date'])->validate();
            }

            $nextFollowup = filled($validated['next_followup_at'] ?? null)
                ? Carbon::parse($validated['next_followup_at'])
                : $this->defaultNextFollowup($callStatus, $visitStatus, $lockedStudent);

            $call = StudentCall::query()->create([
                'student_id' => $lockedStudent->id,
                'enquiry_id' => $enquiry?->id,
                'user_id' => $staff->id,
                'call_status' => $callStatus,
                'call_direction' => $direction,
                'who_answered' => $connected ? WhoAnswered::from($validated['who_answered']) : null,
                'duration_minutes' => (int) ($validated['duration_minutes'] ?? 0),
                'duration_seconds' => (int) ($validated['duration_seconds'] ?? 0),
                'call_notes' => $validated['call_notes'] ?? null,
                'tags' => $validated['tags'] ?? [],
                'visit_status_changed_to' => $visitStatus,
                'lost_reason' => $lostReason?->value,
                'next_followup_at' => $nextFollowup,
                'called_at' => now(),
            ]);

            $this->syncStudentSummary($lockedStudent, $call, $visitStatus, $nextFollowup);
            $this->syncEnquiryAndVisit($enquiry, $staff, $call, $visitStatus, $nextFollowup, $lostReason);

            $this->audit->log(
                action: 'Call Logged',
                auditable: $call,
                newValues: [
                    'student_id' => $lockedStudent->id,
                    'call_status' => $callStatus->value,
                    'staff_user_id' => $staff->id,
                ],
                user: $staff,
            );

            return $call->load(['staff', 'enquiry.course']);
        });

        $this->postCallWhatsApp->maybeQueueAfterConnectedCall($call, $staff);
        $this->postCallWhatsApp->maybeQueueUnreachableRecovery($call, $staff);

        CrmCacheInvalidator::afterCallLogged(
            $staff->id,
            $call->enquiry?->meeting_with_user_id,
        );

        return $call;
    }

    /**
     * Log a call linked to an enrolled-student support case (no lead pipeline side effects).
     *
     * @param  array<string, mixed>  $data
     */
    public function logForCase(\App\Models\StudentCase $case, User $staff, array $data): StudentCall
    {
        if (! $case->isOpen()) {
            throw ValidationException::withMessages([
                'case' => 'This case is already closed.',
            ]);
        }

        if (! app(StudentCaseService::class)->canLogCall($case, $staff)) {
            throw ValidationException::withMessages([
                'case' => 'Only the assigned staff member can log calls on this case.',
            ]);
        }

        $connected = (bool) ($data['call_connected'] ?? false);
        $direction = CallDirection::tryFrom((string) ($data['call_direction'] ?? 'outgoing'))
            ?? CallDirection::Outgoing;

        $rules = [
            'call_connected' => 'required|boolean',
            'call_direction' => 'nullable|in:outgoing,incoming',
            'duration_minutes' => 'nullable|integer|min:0|max:600',
            'duration_seconds' => 'nullable|integer|min:0|max:59',
            'tags' => 'nullable|array',
            'tags.*' => 'string|max:50',
        ];

        if ($connected) {
            $rules['who_answered'] = 'required|in:'.implode(',', array_keys(WhoAnswered::options()));
            $rules['call_notes'] = 'required|string|min:10|max:2000';
        } else {
            $rules['call_status'] = 'required|in:'.implode(',', array_column(CallStatus::cases(), 'value'));
            $rules['call_notes'] = 'nullable|string|max:2000';
        }

        $validated = Validator::make($data, $rules, [
            'call_notes.required' => 'Please add call notes (at least 10 characters) when the call connected.',
            'call_notes.min' => 'Call notes must be at least 10 characters when connected.',
        ])->validate();

        $callStatus = $connected
            ? CallStatus::Connected
            : CallStatus::from($validated['call_status']);

        $student = $case->student;

        if ($student->is_call_blocked) {
            throw ValidationException::withMessages([
                'student' => 'This number is blocked from calling after repeated failed attempts.',
            ]);
        }

        $call = DB::transaction(function () use ($case, $student, $staff, $validated, $connected, $direction, $callStatus): StudentCall {
            $lockedStudent = Student::query()->whereKey($student->id)->lockForUpdate()->firstOrFail();

            $call = StudentCall::query()->create([
                'student_id' => $lockedStudent->id,
                'student_case_id' => $case->id,
                'user_id' => $staff->id,
                'call_status' => $callStatus,
                'call_direction' => $direction,
                'who_answered' => $connected ? WhoAnswered::from($validated['who_answered']) : null,
                'duration_minutes' => (int) ($validated['duration_minutes'] ?? 0),
                'duration_seconds' => (int) ($validated['duration_seconds'] ?? 0),
                'call_notes' => $validated['call_notes'] ?? null,
                'tags' => $validated['tags'] ?? [],
                'called_at' => now(),
            ]);

            $lockedStudent->total_calls = (int) $lockedStudent->total_calls + 1;
            $lockedStudent->last_call_at = $call->called_at;
            $lockedStudent->last_call_status = $call->call_status;
            $lockedStudent->last_call_notes = filled($call->call_notes) ? $call->call_notes : $lockedStudent->last_call_notes;
            $lockedStudent->save();

            $this->audit->log(
                action: 'Case Call Logged',
                auditable: $call,
                newValues: [
                    'student_case_id' => $case->id,
                    'student_id' => $lockedStudent->id,
                    'call_status' => $callStatus->value,
                ],
                user: $staff,
            );

            return $call->load(['staff', 'studentCase']);
        });

        try {
            if ($case->student) {
                app(WebPushService::class)->notifyCaseUpdate($case->student, $case);
            }
        } catch (\Throwable $exception) {
            \Illuminate\Support\Facades\Log::warning('Case update web push failed: '.$exception->getMessage());
        }

        return $call;
    }

    public function suggestFollowUp(?VisitStatus $visitStatus, bool $connected): Carbon
    {
        $now = now();

        if ($connected && $visitStatus && in_array($visitStatus, self::FOLLOWUP_VISIT_STATUSES, true)) {
            $suggested = $now->copy()->addDays(2)->setTime(10, 0);
        } elseif (! $connected) {
            $suggested = $now->copy()->addHours(2)->minute(0)->second(0);
        } else {
            $suggested = $now->copy()->addDay()->setTime(10, 0);
        }

        return $this->clampBusinessHours($suggested->isPast() ? $now->copy()->addHour()->minute(0)->second(0) : $suggested);
    }

    protected function resolveEnquiry(Student $student, User $staff): ?Enquiry
    {
        $assigned = $student->enquiries()
            ->whereDoesntHave('admission')
            ->whereNotNull('calling_assigned_at')
            ->latest('calling_assigned_at')
            ->first();

        if ($assigned) {
            return $assigned;
        }

        return $student->enquiries()
            ->whereDoesntHave('admission')
            ->latest()
            ->first();
    }

    /**
     * Count not-connected attempts since the last lead reopen (or all-time if never reopened).
     */
    public function failedAttemptsSinceReopen(Student $student): int
    {
        $query = StudentCall::query()
            ->where('student_id', $student->id)
            ->whereNull('call_purpose')
            ->whereNull('student_case_id')
            ->whereIn('call_status', CallStatus::notConnectedValues());

        $reopenedAt = is_array($student->custom_data)
            ? ($student->custom_data['lead_reopened_at'] ?? null)
            : null;

        if (is_string($reopenedAt) && filled($reopenedAt)) {
            try {
                $query->where('called_at', '>', Carbon::parse($reopenedAt));
            } catch (\Throwable) {
                // Ignore malformed timestamp
            }
        }

        return $query->count();
    }

    /**
     * Reopen a closed/lost or call-blocked lead so staff can resume calling it.
     */
    public function reopenLead(Student $student, User $staff, ?string $reason = null): void
    {
        DB::transaction(function () use ($student, $staff, $reason): void {
            $lockedStudent = Student::query()->whereKey($student->id)->lockForUpdate()->firstOrFail();

            $customData = is_array($lockedStudent->custom_data) ? $lockedStudent->custom_data : [];
            $customData['lead_reopened_at'] = now()->toIso8601String();
            $customData['lead_reopened_by'] = $staff->id;

            if (filled($reason)) {
                $customData['lead_reopened_reason'] = trim((string) $reason);
            }

            $lockedStudent->is_call_blocked = false;
            $lockedStudent->call_blocked_reason = null;
            $lockedStudent->call_blocked_at = null;
            $lockedStudent->next_call_followup_at = now();
            $lockedStudent->custom_data = $customData;
            $lockedStudent->save();

            $hasConnectedCall = StudentCall::query()
                ->where('student_id', $lockedStudent->id)
                ->where('call_status', CallStatus::Connected)
                ->exists();

            $restoredStatus = $hasConnectedCall
                ? VisitStatus::FollowUpRequired
                : VisitStatus::NotCalled;

            $lockedStudent->enquiries()
                ->whereIn('latest_visit_status', VisitStatus::closedValues())
                ->update(['latest_visit_status' => $restoredStatus->value]);

            $this->audit->log(
                action: 'Lead Reopened',
                auditable: $lockedStudent,
                newValues: [
                    'restored_status' => $restoredStatus->value,
                    'reopened_by_user_id' => $staff->id,
                    'reason' => filled($reason) ? trim((string) $reason) : null,
                ],
                user: $staff,
            );
        });

        CrmCacheInvalidator::afterCallLogged($staff->id);
        CrmCacheInvalidator::afterEnquiryChange();
    }

    protected function requiresFollowUpDate(
        bool $connected,
        ?VisitStatus $visitStatus,
        CallStatus $callStatus,
        Student $student,
    ): bool {
        if ($visitStatus && in_array($visitStatus, self::TERMINAL_VISIT_STATUSES, true)) {
            return false;
        }

        if ($this->willHitNotConnectedCap($student, $callStatus, includingCurrentAttempt: true)) {
            return false;
        }

        if ($connected && $visitStatus && in_array($visitStatus, self::FOLLOWUP_VISIT_STATUSES, true)) {
            return true;
        }

        return false;
    }

    protected function willHitNotConnectedCap(Student $student, CallStatus $callStatus, bool $includingCurrentAttempt = false): bool
    {
        if ($callStatus->isConnected()) {
            return false;
        }

        $failedAttempts = $this->failedAttemptsSinceReopen($student) + ($includingCurrentAttempt ? 1 : 0);

        return $failedAttempts >= self::MAX_NOT_CONNECTED_ATTEMPTS;
    }

    protected function defaultNextFollowup(
        CallStatus $callStatus,
        ?VisitStatus $visitStatus,
        Student $student,
    ): ?Carbon {
        if ($visitStatus && in_array($visitStatus, self::TERMINAL_VISIT_STATUSES, true)) {
            return null;
        }

        if ($callStatus->isConnected() && $visitStatus && ! in_array($visitStatus, self::TERMINAL_VISIT_STATUSES, true)) {
            return $this->suggestFollowUp($visitStatus, true);
        }

        if (! $callStatus->isConnected()) {
            if ($this->willHitNotConnectedCap($student, $callStatus, includingCurrentAttempt: true)) {
                return null;
            }

            $retry = match ($callStatus) {
                CallStatus::NoAnswer, CallStatus::NotReachable, CallStatus::SwitchedOff => now()->addDay(),
                CallStatus::Busy => now()->addHours(2),
                CallStatus::Callback => now()->addHours(4),
                CallStatus::WrongNumber => null,
                default => null,
            };

            return $retry ? $this->clampBusinessHours($retry) : null;
        }

        return null;
    }

    protected function syncStudentSummary(
        Student $student,
        StudentCall $call,
        ?VisitStatus $visitStatus,
        ?Carbon $nextFollowup,
    ): void {
        $student->total_calls = (int) $student->total_calls + 1;
        $student->last_call_at = $call->called_at;
        $student->last_call_status = $call->call_status;
        $student->last_call_notes = filled($call->call_notes) ? $call->call_notes : $student->last_call_notes;
        $student->next_call_followup_at = $nextFollowup;

        if ($visitStatus === VisitStatus::NotInterested) {
            $student->next_call_followup_at = null;
            $this->applyPermanentBlock($student, 'not_interested');
        }

        if ($visitStatus === VisitStatus::Unreachable || (! $call->call_status->isConnected() && $this->willHitNotConnectedCap($student, $call->call_status))) {
            $student->next_call_followup_at = null;
            $this->applyPermanentBlock($student, 'max_not_connected_attempts');
        }

        $student->save();
    }

    protected function syncEnquiryAndVisit(
        ?Enquiry $enquiry,
        User $staff,
        StudentCall $call,
        ?VisitStatus $visitStatus,
        ?Carbon $nextFollowup,
        ?LostReason $lostReason = null,
    ): void {
        if (! $enquiry) {
            return;
        }

        if ($visitStatus) {
            $updates = ['latest_visit_status' => $visitStatus];

            if ($visitStatus === VisitStatus::NotInterested && $lostReason !== null) {
                $updates['lost_reason'] = $lostReason->value;
            } elseif ($visitStatus !== VisitStatus::NotInterested) {
                $updates['lost_reason'] = null;
            }

            $enquiry->update($updates);
        }
    }

    protected function applyPermanentBlock(Student $student, string $reason): void
    {
        $student->is_call_blocked = true;
        $student->call_blocked_reason = $reason;
        $student->call_blocked_at ??= now();
    }

    protected function clampBusinessHours(Carbon $suggested): Carbon
    {
        if ($suggested->hour < 9) {
            $suggested->setTime(9, 0);
        } elseif ($suggested->hour >= 20) {
            $suggested->addDay()->setTime(9, 0);
        }

        return $suggested;
    }
}
