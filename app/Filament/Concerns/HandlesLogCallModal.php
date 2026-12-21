<?php

namespace App\Filament\Concerns;

use App\Enums\CallQuickTag;
use App\Enums\LicenseFeature;
use App\Enums\VisitStatus;
use App\Models\Student;
use App\Services\CallLogService;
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
     * @var array<string, mixed>
     */
    public array $logCallForm = [
        'call_direction' => null,
        'call_connected' => null,
        'call_status' => null,
        'who_answered' => null,
        'visit_status' => null,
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
        $this->logCallForm = [
            'call_direction' => null,
            'call_connected' => null,
            'call_status' => null,
            'who_answered' => null,
            'visit_status' => null,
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
                $case = \App\Models\StudentCase::query()->findOrFail($this->logCallStudentCaseId);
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
