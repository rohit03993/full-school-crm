<?php

namespace App\Filament\Concerns;

use App\Enums\CallDirection;
use App\Enums\CallQuickTag;
use App\Enums\CallStatus;
use App\Enums\EnrolledCallPurpose;
use App\Enums\LicenseFeature;
use App\Enums\LostReason;
use App\Enums\VisitStatus;
use App\Enums\WhoAnswered;
use App\Models\Student;
use App\Models\User;
use App\Services\CallLogService;
use App\Services\SecureDialService;
use App\Support\CrmAccess;
use App\Support\FeatureGate;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\On;

trait HandlesLogCallModal
{
    public bool $showLogCallModal = false;

    public ?string $logCallTagPick = null;

    public ?int $logCallStudentCaseId = null;

    /**
     * lead | enrolled | case
     */
    public string $logCallContext = 'lead';

    /**
     * Current guided wizard step: direction | connected | reason | who | visit_status | purpose | notes | followup
     */
    public string $logCallStep = 'direction';

    public ?string $logCallStepError = null;

    public bool $showCustomFollowUpDate = false;

    public bool $showCustomFollowUpTime = false;

    /**
     * @var array<string, mixed>
     */
    public array $logCallForm = [
        'call_direction' => null,
        'call_connected' => null,
        'call_status' => null,
        'who_answered' => null,
        'visit_status' => null,
        'lost_reason' => null,
        'call_purpose' => null,
        'duration_minutes' => null,
        'duration_seconds' => null,
        'call_notes' => null,
        'tags' => [],
        'next_followup_at' => null,
    ];

    abstract protected function pendingCallMatchesStudent(int $studentId): bool;

    abstract protected function logCallTargetStudent(): ?Student;

    #[On('open-pending-call-log')]
    public function openPendingCallLog(int $studentId, ?int $durationMinutes = null, ?int $durationSeconds = null): void
    {
        if (! $this->pendingCallMatchesStudent($studentId)) {
            return;
        }

        $this->js('window.CrmPendingCall.clearPending()');

        if ($this->showLogCallModal) {
            return;
        }

        $this->openLogCallModal();

        // Elapsed time since Dial was tapped (tel:). Staff can still edit the fields.
        if ($durationMinutes !== null || $durationSeconds !== null) {
            $this->logCallForm['duration_minutes'] = max(0, min(600, (int) ($durationMinutes ?? 0)));
            $this->logCallForm['duration_seconds'] = max(0, min(59, (int) ($durationSeconds ?? 0)));
        }
    }

    /**
     * Server-verified, rate-limited, audited Click-to-Dial for staff in masked mode
     * (mobile digits are never rendered in HTML or Livewire state).
     */
    public function initiateSecureDial(?int $studentId = null): void
    {
        $staff = Auth::user();

        if (! $staff instanceof User) {
            return;
        }

        $student = $studentId !== null
            ? Student::query()->find($studentId)
            : $this->logCallTargetStudent();

        if (! $student instanceof Student) {
            Notification::make()
                ->title('Could not dial')
                ->body('Record not found.')
                ->warning()
                ->send();

            return;
        }

        try {
            $payload = app(SecureDialService::class)->authorizeAndBuildDialPayload($staff, $student);
        } catch (ValidationException $exception) {
            Notification::make()
                ->title('Call blocked')
                ->body(collect($exception->errors())->flatten()->first() ?? 'You cannot dial this number right now.')
                ->danger()
                ->send();

            return;
        }

        $this->dispatch(
            'crm-secure-dial-launch',
            student_id: $payload['student_id'],
            name: $payload['name'],
            phone_label: $payload['phone_label'],
            tel_url: $payload['tel_url'],
            not_connected_attempts: $payload['not_connected_attempts'],
        );
    }

    public function openLogCallModal(): void
    {
        if (! FeatureGate::enabled(LicenseFeature::Calls)) {
            Notification::make()
                ->title('Calling module is not enabled')
                ->warning()
                ->send();

            return;
        }

        if (! CrmAccess::canViewCallLog(Auth::user())) {
            Notification::make()
                ->title('You cannot log calls')
                ->warning()
                ->send();

            return;
        }

        $preserveCaseId = $this->logCallStudentCaseId;
        $this->resetLogCallForm();
        $this->logCallStudentCaseId = $preserveCaseId;
        $this->logCallContext = $this->resolveLogCallContext($this->logCallTargetStudent());
        $this->showLogCallModal = true;
    }

    public function closeLogCallModal(): void
    {
        $this->showLogCallModal = false;
    }

    public function updatedLogCallFormCallConnected(): void
    {
        $this->logCallForm['call_status'] = null;
        $this->logCallForm['who_answered'] = null;
        $this->logCallForm['visit_status'] = null;
        $this->logCallForm['lost_reason'] = null;
        $this->logCallForm['call_purpose'] = null;
        $this->logCallForm['tags'] = [];
        $this->logCallTagPick = null;
        $this->logCallForm['next_followup_at'] = null;
    }

    public function updatedLogCallTagPick(?string $value): void
    {
        if (blank($value)) {
            return;
        }

        if (array_key_exists($value, CallQuickTag::options())) {
            $tags = array_values($this->logCallForm['tags'] ?? []);

            if (! in_array($value, $tags, true)) {
                $tags[] = $value;
            }

            $this->logCallForm['tags'] = $tags;
        }

        $this->logCallTagPick = null;
    }

    public function removeLogCallTag(string $value): void
    {
        $this->logCallForm['tags'] = array_values(array_filter(
            $this->logCallForm['tags'] ?? [],
            fn (mixed $tag): bool => (string) $tag !== $value,
        ));
    }

    public function toggleLogCallTag(string $value): void
    {
        if (! array_key_exists($value, CallQuickTag::options())) {
            return;
        }

        $tags = array_values($this->logCallForm['tags'] ?? []);

        if (in_array($value, $tags, true)) {
            $tags = array_values(array_filter($tags, fn (mixed $tag): bool => (string) $tag !== $value));
        } else {
            $tags[] = $value;
        }

        $this->logCallForm['tags'] = $tags;
    }

    /**
     * Ordered wizard steps for the current call context & connection state.
     *
     * @return list<string>
     */
    public function logCallSteps(): array
    {
        $steps = ['direction', 'connected'];
        $rawConnected = $this->logCallForm['call_connected'] ?? null;
        $connectionChosen = in_array($rawConnected, [true, false, 0, 1, '0', '1'], true);
        $connected = in_array($rawConnected, [true, 1, '1'], true);

        if (! $connectionChosen) {
            $steps[] = 'who';

            if ($this->logCallContext === 'lead') {
                $steps[] = 'visit_status';
            } elseif ($this->logCallContext === 'enrolled') {
                $steps[] = 'purpose';
            }

            $steps[] = 'notes';

            if ($this->logCallContext !== 'case') {
                $steps[] = 'followup';
            }

            return $steps;
        }

        if ($connected) {
            $steps[] = 'who';

            if ($this->logCallContext === 'lead') {
                $steps[] = 'visit_status';
            } elseif ($this->logCallContext === 'enrolled') {
                $steps[] = 'purpose';
            }
        } else {
            $steps[] = 'reason';

            if ($this->logCallContext === 'enrolled') {
                $steps[] = 'purpose';
            }
        }

        $steps[] = 'notes';

        $visitStatusVal = (string) ($this->logCallForm['visit_status'] ?? '');
        $callStatusVal = (string) ($this->logCallForm['call_status'] ?? '');
        $isTerminalLeadOutcome = $this->logCallContext === 'lead'
            && (
                ($connected && in_array($visitStatusVal, [
                    VisitStatus::NotInterested->value,
                    VisitStatus::Unreachable->value,
                    VisitStatus::Joined->value,
                ], true))
                || (! $connected && $callStatusVal === CallStatus::WrongNumber->value)
            );

        if ($this->logCallContext !== 'case' && ! $isTerminalLeadOutcome) {
            $steps[] = 'followup';
        }

        return $steps;
    }

    public function pickCallDirection(string $value): void
    {
        if (! CallDirection::tryFrom($value)) {
            return;
        }

        $this->logCallForm['call_direction'] = $value;
        $this->logCallStepError = null;
        $this->logCallStep = 'connected';
    }

    public function pickCallConnected(string $value): void
    {
        if (! in_array($value, ['0', '1'], true)) {
            return;
        }

        $previous = $this->logCallForm['call_connected'] ?? null;
        $this->logCallForm['call_connected'] = $value;

        if ((string) $previous !== $value) {
            $this->updatedLogCallFormCallConnected();
        }

        $this->logCallStepError = null;
        $this->logCallStep = $value === '1' ? 'who' : 'reason';
    }

    public function pickCallStatus(string $value): void
    {
        if (! array_key_exists($value, CallStatus::notConnectedOptions())) {
            return;
        }

        $this->logCallForm['call_status'] = $value;

        if ($value === CallStatus::WrongNumber->value && $this->logCallContext === 'lead') {
            $this->logCallForm['next_followup_at'] = null;
        }

        $this->logCallStepError = null;
        $this->logCallStep = $this->logCallContext === 'enrolled' ? 'purpose' : 'notes';
    }

    public function pickWhoAnswered(string $value): void
    {
        if (! array_key_exists($value, WhoAnswered::options())) {
            return;
        }

        $this->logCallForm['who_answered'] = $value;
        $this->logCallStepError = null;
        $this->logCallStep = match ($this->logCallContext) {
            'lead' => 'visit_status',
            'enrolled' => 'purpose',
            default => 'notes',
        };
    }

    public function pickVisitStatus(string $value): void
    {
        if (! VisitStatus::tryFrom($value)) {
            return;
        }

        $this->logCallForm['visit_status'] = $value;
        $this->updatedLogCallFormVisitStatus($value);
        $this->logCallStepError = null;

        if ($value === VisitStatus::NotInterested->value) {
            return;
        }

        $this->logCallForm['lost_reason'] = null;
        $this->logCallStep = 'notes';
    }

    public function pickLostReason(string $value): void
    {
        if (! LostReason::tryFrom($value)) {
            return;
        }

        $this->logCallForm['lost_reason'] = $value;
        $this->logCallStepError = null;
        $this->logCallStep = 'notes';
    }

    public function pickCallPurpose(string $value): void
    {
        if (! array_key_exists($value, EnrolledCallPurpose::options())) {
            return;
        }

        $this->logCallForm['call_purpose'] = $value;
        $this->logCallStepError = null;
        $this->logCallStep = 'notes';
    }

    public function pickQuickFollowUp(string $preset): void
    {
        $this->logCallStepError = null;

        $this->logCallForm['next_followup_at'] = match ($preset) {
            'tomorrow_11' => now()->addDay()->setTime(11, 0)->format('Y-m-d\TH:i'),
            'in_2_days' => now()->addDays(2)->setTime(11, 0)->format('Y-m-d\TH:i'),
            'in_7_days' => now()->addDays(7)->setTime(11, 0)->format('Y-m-d\TH:i'),
            'clear' => null,
            default => $this->logCallForm['next_followup_at'] ?? null,
        };
    }

    public function pickFollowUpDate(string $date): void
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return;
        }

        $this->logCallStepError = null;
        $existing = (string) ($this->logCallForm['next_followup_at'] ?? '');
        $time = '11:00';

        if (str_contains($existing, 'T')) {
            $parts = explode('T', $existing, 2);
            if (preg_match('/^\d{2}:\d{2}$/', $parts[1] ?? '')) {
                $time = $parts[1];
            }
        }

        $candidate = \Illuminate\Support\Carbon::parse($date.' '.$time);

        // If the caller tapped Today (or a date) while keeping an earlier time that is already
        // in the past, automatically advance to the next valid future slot so Save never fails.
        if (! $candidate->isFuture()) {
            $nextSlot = now()->copy()->addHours(2);
            $roundedMin = (int) (ceil($nextSlot->minute / 15) * 15);
            if ($roundedMin >= 60) {
                $nextSlot->addHour()->minute(0)->second(0);
            } else {
                $nextSlot->minute($roundedMin)->second(0);
            }

            if ($nextSlot->toDateString() === $date && $nextSlot->hour < 20) {
                $candidate = $nextSlot;
            } elseif (now()->hour < 19 && $date === now()->toDateString()) {
                $candidate = now()->copy()->setTime(19, 30);
            } else {
                $candidate = now()->copy()->addDay()->setTime(10, 0);
            }
        }

        $this->logCallForm['next_followup_at'] = $candidate->format('Y-m-d\TH:i');
    }

    public function pickFollowUpTime(string $time): void
    {
        $this->logCallStepError = null;

        if ($time === 'in_2_hours') {
            $target = now()->addHours(2);
            $roundedMin = (int) (ceil($target->minute / 15) * 15);
            if ($roundedMin >= 60) {
                $target->addHour()->minute(0)->second(0);
            } else {
                $target->minute($roundedMin)->second(0);
            }

            if ($target->hour >= 20) {
                $target = now()->copy()->addDay()->setTime(10, 0);
            }

            $this->logCallForm['next_followup_at'] = $target->format('Y-m-d\TH:i');
            $this->showCustomFollowUpDate = false;
            $this->showCustomFollowUpTime = false;

            return;
        }

        if (! preg_match('/^\d{2}:\d{2}$/', $time)) {
            return;
        }

        $existing = (string) ($this->logCallForm['next_followup_at'] ?? '');
        $date = null;

        if (str_contains($existing, 'T')) {
            $parts = explode('T', $existing, 2);
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $parts[0] ?? '')) {
                $date = $parts[0];
            }
        }

        [$h, $m] = array_map('intval', explode(':', $time));

        if ($date === null) {
            $todaySlot = now()->copy()->setTime($h, $m);
            $date = $todaySlot->isFuture() ? now()->toDateString() : now()->addDay()->toDateString();
        } else {
            $chosen = \Illuminate\Support\Carbon::parse($date.' '.$time);
            if (! $chosen->isFuture()) {
                $date = now()->copy()->addDay()->toDateString();
            }
        }

        $this->logCallForm['next_followup_at'] = $date.'T'.$time;
    }

    public function toggleCustomFollowUpDate(): void
    {
        $this->showCustomFollowUpDate = ! $this->showCustomFollowUpDate;
    }

    public function toggleCustomFollowUpTime(): void
    {
        $this->showCustomFollowUpTime = ! $this->showCustomFollowUpTime;
    }

    public function clearFollowUp(): void
    {
        $this->logCallStepError = null;
        $this->logCallForm['next_followup_at'] = null;
        $this->showCustomFollowUpDate = false;
        $this->showCustomFollowUpTime = false;
    }

    public function goToLogCallStep(string $step): void
    {
        if (in_array($step, $this->logCallSteps(), true)) {
            $this->logCallStepError = null;
            $this->logCallStep = $step;
        }
    }

    public function prevLogCallStep(): void
    {
        $steps = $this->logCallSteps();
        $index = array_search($this->logCallStep, $steps, true);

        if ($index !== false && $index > 0) {
            $this->logCallStepError = null;
            $this->logCallStep = $steps[$index - 1];
        }
    }

    public function nextLogCallStep(): void
    {
        $steps = $this->logCallSteps();
        $index = array_search($this->logCallStep, $steps, true);

        if ($index === false || ! isset($steps[$index + 1])) {
            return;
        }

        $connected = in_array($this->logCallForm['call_connected'] ?? null, [true, 1, '1'], true);

        if ($this->logCallStep === 'direction' && blank($this->logCallForm['call_direction'] ?? null)) {
            $this->logCallStepError = 'Choose Outgoing or Incoming to continue.';

            return;
        }

        if ($this->logCallStep === 'connected' && ! in_array($this->logCallForm['call_connected'] ?? null, [true, false, 0, 1, '0', '1'], true)) {
            $this->logCallStepError = 'Choose whether the call connected.';

            return;
        }

        if ($this->logCallStep === 'reason' && blank($this->logCallForm['call_status'] ?? null)) {
            $this->logCallStepError = 'Choose why the call did not connect.';

            return;
        }

        if ($this->logCallStep === 'who' && blank($this->logCallForm['who_answered'] ?? null)) {
            $this->logCallStepError = 'Choose who answered the call.';

            return;
        }

        if ($this->logCallStep === 'visit_status' && blank($this->logCallForm['visit_status'] ?? null)) {
            $this->logCallStepError = 'Choose the lead status after this call.';

            return;
        }

        if ($this->logCallStep === 'visit_status'
            && ($this->logCallForm['visit_status'] ?? null) === VisitStatus::NotInterested->value
            && blank($this->logCallForm['lost_reason'] ?? null)) {
            $this->logCallStepError = 'Choose why this lead is not interested.';

            return;
        }

        if ($this->logCallStep === 'purpose' && blank($this->logCallForm['call_purpose'] ?? null)) {
            $this->logCallStepError = 'Choose the call purpose.';

            return;
        }

        if ($this->logCallStep === 'notes' && $connected) {
            $notes = trim((string) ($this->logCallForm['call_notes'] ?? ''));

            if (mb_strlen($notes) < 10) {
                $this->logCallStepError = 'Please write at least 10 characters about what was discussed.';

                return;
            }
        }

        $this->logCallStepError = null;
        $this->logCallStep = $steps[$index + 1];
    }

    public function updatedLogCallFormVisitStatus(?string $value): void
    {
        if ($this->logCallContext !== 'lead') {
            return;
        }

        if (! ($this->logCallForm['call_connected'] ?? false) || blank($value)) {
            return;
        }

        $visitStatus = VisitStatus::tryFrom($value);

        if ($visitStatus && in_array($visitStatus, CallLogService::FOLLOWUP_VISIT_STATUSES, true)) {
            $this->logCallForm['next_followup_at'] = app(CallLogService::class)
                ->suggestFollowUp($visitStatus, true)
                ->format('Y-m-d\TH:i');

            return;
        }

        if ($visitStatus && in_array($visitStatus, CallLogService::TERMINAL_VISIT_STATUSES, true)) {
            $this->logCallForm['next_followup_at'] = null;
        }
    }

    protected function resolveLogCallContext(?Student $student): string
    {
        if ($this->logCallStudentCaseId) {
            return 'case';
        }

        if ($student && app(CallLogService::class)->isEnrolledCallContext($student)) {
            return 'enrolled';
        }

        return 'lead';
    }

    protected function resetLogCallForm(): void
    {
        $this->logCallStudentCaseId = null;
        $this->logCallContext = 'lead';
        $this->logCallTagPick = null;
        $this->logCallStep = 'direction';
        $this->logCallStepError = null;
        $this->showCustomFollowUpDate = false;
        $this->showCustomFollowUpTime = false;
        $this->logCallForm = [
            'call_direction' => null,
            'call_connected' => null,
            'call_status' => null,
            'who_answered' => null,
            'visit_status' => null,
            'lost_reason' => null,
            'call_purpose' => null,
            'duration_minutes' => null,
            'duration_seconds' => null,
            'call_notes' => null,
            'tags' => [],
            'next_followup_at' => null,
        ];
    }

    protected function persistLogCall(Student $student, CallLogService $callLog): bool
    {
        if (! FeatureGate::enabled(LicenseFeature::Calls)) {
            Notification::make()
                ->title('Calling module is not enabled')
                ->warning()
                ->send();

            return false;
        }

        try {
            if ($this->logCallStudentCaseId) {
                $case = \App\Models\StudentCase::query()->find($this->logCallStudentCaseId);

                if (! $case) {
                    Notification::make()
                        ->title('Case not found')
                        ->body('This case was removed or is no longer available.')
                        ->warning()
                        ->send();

                    return false;
                }

                $callLog->logForCase($case, Auth::user(), $this->logCallForm);
            } elseif ($callLog->isEnrolledCallContext($student)) {
                $callLog->logForEnrolledStudent($student, Auth::user(), $this->logCallForm);
            } else {
                $callLog->log($student, Auth::user(), $this->logCallForm);
            }
        } catch (ValidationException $exception) {
            Notification::make()
                ->title('Could not log call')
                ->body(collect($exception->errors())->flatten()->first() ?? 'Please check the form.')
                ->danger()
                ->send();

            return false;
        }

        return true;
    }
}
