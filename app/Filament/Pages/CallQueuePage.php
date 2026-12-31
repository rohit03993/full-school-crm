<?php

namespace App\Filament\Pages;

use App\Enums\CallDirection;
use App\Enums\CallStatus;
use App\Enums\CrmPermission;
use App\Enums\LicenseFeature;
use App\Enums\StaffJobRole;
use App\Filament\Concerns\HandlesLogCallModal;
use App\Models\Student;
use App\Models\StudentCall;
use App\Services\CallLogService;
use App\Services\CallQueueService;
use App\Support\CrmAccess;
use App\Support\CrmHint;
use App\Support\CrmMenuLabels;
use App\Support\CrmNavigation;
use App\Support\FeatureGate;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use UnitEnum;

class CallQueuePage extends Page
{
    use HandlesLogCallModal;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedPhone;

    protected static ?string $navigationLabel = null;

    protected static ?string $title = null;

    protected static ?int $navigationSort = 12;

    public static function getNavigationLabel(): string
    {
        return CrmMenuLabels::callQueue();
    }

    public function getTitle(): string
    {
        return CrmMenuLabels::callQueue();
    }

    protected static string|UnitEnum|null $navigationGroup = CrmNavigation::GROUP_LEADS;

    public static function canAccess(): bool
    {
        if (! FeatureGate::enabled(LicenseFeature::Calls)) {
            return false;
        }

        return CrmAccess::can(Auth::user(), CrmPermission::LeadsCall);
    }

    public function getSubheading(): ?string
    {
        return CrmHint::text('call.queue');
    }

    public ?int $currentStudentId = null;

    /**
     * @var array<string, mixed>
     */
    public array $stats = [];

    /**
     * @var array<string, mixed>|null
     */
    public ?array $currentLead = null;

    /**
     * @var array<int, array<string, mixed>>
     */
    public array $scheduledLeads = [];

    /**
     * Today's pending and newly assigned leads, in the queue's saved order.
     *
     * @var array<int, array<string, mixed>>
     */
    public array $todayLeads = [];

    /**
     * @var array<int, array<string, mixed>>
     */
    public array $recentCalls = [];

    public bool $dayListPassed = false;

    public string $mobileFilter = 'all';

    public function setMobileFilter(string $filter): void
    {
        if (! in_array($filter, ['all', 'overdue', 'new'], true)) {
            return;
        }

        $this->mobileFilter = $filter;
        $this->dayListPassed = false;

        $filtered = $this->filteredTodayList();
        $first = $filtered[0] ?? null;

        if ($first) {
            $this->currentStudentId = (int) $first['id'];
            $this->currentLead = $first;
            $this->recentCalls = $this->recentCallsForCurrent();
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function filteredTodayList(): array
    {
        $list = $this->todayList();

        if ($this->mobileFilter === 'overdue') {
            return array_values(array_filter($list, fn (array $row): bool => ! empty($row['is_overdue'])));
        }

        if ($this->mobileFilter === 'new') {
            return array_values(array_filter($list, fn (array $row): bool => ! empty($row['is_new_today'])));
        }

        return $list;
    }

    public function mount(CallQueueService $queue): void
    {
        $this->refreshQueue($queue);
    }

    protected function pendingCallMatchesStudent(int $studentId): bool
    {
        if ((int) $this->currentStudentId === $studentId) {
            return true;
        }

        foreach ($this->todayLeads as $lead) {
            if ((int) ($lead['id'] ?? 0) !== $studentId) {
                continue;
            }

            $this->currentStudentId = $studentId;
            $this->currentLead = $lead;

            return true;
        }

        return false;
    }

    protected function logCallTargetStudent(): ?Student
    {
        if (! $this->currentStudentId) {
            return null;
        }

        return Student::query()->find($this->currentStudentId);
    }

    public function refreshQueue(CallQueueService $queue): void
    {
        $staff = Auth::user();
        $this->stats = $queue->todayStats($staff);

        $students = $queue->dueQueue($staff, 100);
        $this->todayLeads = $students
            ->map(fn (Student $student): array => $queue->leadPayload($student))
            ->values()
            ->all();
        $current = $this->currentStudentId
            ? $students->firstWhere('id', $this->currentStudentId)
            : $students->first();

        if (! $current && $students->isNotEmpty()) {
            $current = $students->first();
        }

        $keptId = $this->currentStudentId;
        $this->currentStudentId = $current?->id;
        $this->currentLead = $current ? $queue->leadPayload($current) : null;

        if ($this->counsellorOnPhoneQueue()) {
            $ordered = $this->todayList();
            $match = null;

            if ($keptId) {
                foreach ($ordered as $lead) {
                    if ((int) ($lead['id'] ?? 0) === (int) $keptId) {
                        $match = $lead;
                        break;
                    }
                }
            }

            $pick = $match ?? ($ordered[0] ?? null);
            $this->currentStudentId = $pick['id'] ?? null;
            $this->currentLead = $pick;
        }

        $this->recentCalls = $this->recentCallsForCurrent();

        $this->scheduledLeads = $queue->scheduledQueue($staff, 15)
            ->map(fn (Student $student): array => $queue->leadPayload($student))
            ->values()
            ->all();
    }

    public function skipLead(CallQueueService $queue): void
    {
        $staff = Auth::user();
        if (! $staff) {
            return;
        }

        if ($this->todayLeads === []) {
            $this->refreshQueue($queue);
        }

        $ordered = $this->counsellorOnPhoneQueue()
            ? $this->todayList()
            : $this->todayLeads;

        $count = count($ordered);

        if ($count === 0) {
            $this->currentStudentId = null;
            $this->currentLead = null;
            $this->showLogCallModal = false;
            $this->stats = $queue->todayStats($staff);

            Notification::make()
                ->title('Queue complete')
                ->body('No more leads in today\'s call queue.')
                ->success()
                ->send();

            return;
        }

        $currentIndex = null;
        foreach ($ordered as $idx => $lead) {
            if ((int) ($lead['id'] ?? 0) === (int) $this->currentStudentId) {
                $currentIndex = $idx;
                break;
            }
        }

        $nextIndex = $currentIndex === null ? 0 : $currentIndex + 1;
        $wrapped = false;

        if ($nextIndex >= $count) {
            $nextIndex = 0;
            $wrapped = true;
        }

        $nextLead = $ordered[$nextIndex];
        $this->currentStudentId = (int) $nextLead['id'];
        $this->showLogCallModal = false;
        $this->dayListPassed = false;
        $this->js("sessionStorage.removeItem('crmCallStartedFor'); window.CrmPendingCall?.clearPending?.();");
        $this->refreshQueue($queue);

        if ($wrapped && $count > 1) {
            Notification::make()
                ->title('Back to first remaining lead')
                ->body('You reached the end of your due list — cycling back to skipped leads.')
                ->info()
                ->send();
        }
    }

    public function selectQueueLead(int $studentId, CallQueueService $queue): void
    {
        $staff = Auth::user();

        if (! $staff || ! $queue->dueQueue($staff, 100)->contains('id', $studentId)) {
            return;
        }

        $this->currentStudentId = $studentId;
        $this->dayListPassed = false;
        $this->showLogCallModal = false;
        $this->js("sessionStorage.removeItem('crmCallStartedFor')");
        $this->refreshQueue($queue);
    }

    public function submitLogCall(CallLogService $callLog, CallQueueService $queue): void
    {
        if (! $this->currentStudentId) {
            return;
        }

        $student = Student::query()->find($this->currentStudentId);

        if (! $student) {
            Notification::make()->title('Lead not found')->warning()->send();
            $this->refreshQueue($queue);

            return;
        }

        if (! $this->persistLogCall($student, $callLog)) {
            return;
        }

        $this->showLogCallModal = false;
        $this->resetLogCallForm();

        Notification::make()
            ->title('Call logged')
            ->success()
            ->send();

        $this->js("sessionStorage.removeItem('crmCallStartedFor'); window.CrmPendingCall?.clearPending?.();");
        $this->currentStudentId = null;
        $this->dayListPassed = false;
        $this->refreshQueue($queue);
    }

    /**
     * 1-tap missed-call disposition on the Power-Dialer card: logs an outgoing not-connected
     * attempt, schedules smart retry automatically (or marks Unreachable on the 5th attempt),
     * and advances directly to the next lead in the queue.
     */
    public function quickLogMissedCall(string $statusValue, CallLogService $callLog, CallQueueService $queue): void
    {
        if (! $this->currentStudentId) {
            return;
        }

        $allowed = [
            CallStatus::NoAnswer->value,
            CallStatus::Busy->value,
            CallStatus::SwitchedOff->value,
            CallStatus::NotReachable->value,
            CallStatus::WrongNumber->value,
        ];

        if (! in_array($statusValue, $allowed, true)) {
            return;
        }

        $student = Student::query()->find($this->currentStudentId);
        $staff = Auth::user();

        if (! $student || ! $staff) {
            return;
        }

        try {
            $call = $callLog->log($student, $staff, [
                'call_direction' => CallDirection::Outgoing->value,
                'call_connected' => false,
                'call_status' => $statusValue,
            ]);
        } catch (ValidationException $exception) {
            Notification::make()
                ->title('Could not log missed call')
                ->body(collect($exception->errors())->flatten()->first() ?? 'Please check this lead.')
                ->danger()
                ->send();

            return;
        }

        $freshStudent = $student->fresh();
        $attempts = $callLog->failedAttemptsSinceReopen($freshStudent);
        $label = CallStatus::from($statusValue)->label();

        if ($statusValue === CallStatus::WrongNumber->value) {
            Notification::make()
                ->title('Wrong Number logged')
                ->body($freshStudent->name.' marked Not Interested and moved to Closed / Lost.')
                ->warning()
                ->send();
        } elseif ($freshStudent->is_call_blocked) {
            Notification::make()
                ->title("{$label} logged ({$attempts}/".CallLogService::MAX_NOT_CONNECTED_ATTEMPTS.')')
                ->body($freshStudent->name.' marked Unreachable and moved to Closed / Lost.')
                ->warning()
                ->send();
        } else {
            $retry = $call->next_followup_at?->format('d M, h:i A');
            Notification::make()
                ->title("{$label} logged ({$attempts}/".CallLogService::MAX_NOT_CONNECTED_ATTEMPTS.')')
                ->body($retry ? "Next retry scheduled for {$retry}." : 'Moved to next lead.')
                ->success()
                ->send();
        }

        $this->showLogCallModal = false;
        $this->resetLogCallForm();
        $this->js("sessionStorage.removeItem('crmCallStartedFor'); window.CrmPendingCall?.clearPending?.();");
        $this->currentStudentId = null;
        $this->dayListPassed = false;
        $this->refreshQueue($queue);
    }

    public function skipToNextDayLead(CallQueueService $queue): void
    {
        $ordered = $this->todayList();
        $found = false;

        foreach ($ordered as $lead) {
            if ($found) {
                $this->currentStudentId = (int) $lead['id'];
                $this->dayListPassed = false;
                $this->showLogCallModal = false;
                $this->js("sessionStorage.removeItem('crmCallStartedFor')");
                $this->refreshQueue($queue);

                return;
            }

            if ((int) ($lead['id'] ?? 0) === (int) $this->currentStudentId) {
                $found = true;
            }
        }

        $this->showLogCallModal = false;
        $this->dayListPassed = true;
        $this->js("sessionStorage.removeItem('crmCallStartedFor')");
    }

    public function restartDayList(CallQueueService $queue): void
    {
        $this->dayListPassed = false;
        $this->currentStudentId = null;
        $this->showLogCallModal = false;
        $this->refreshQueue($queue);
    }

    private function counsellorOnPhoneQueue(): bool
    {
        $user = Auth::user();

        return $user !== null && in_array(StaffJobRole::Counsellor->value, CrmAccess::jobRoleNamesFor($user), true);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function recentCallsForCurrent(): array
    {
        if (! $this->currentStudentId) {
            return [];
        }

        return StudentCall::query()
            ->where('student_id', $this->currentStudentId)
            ->with('staff:id,name')
            ->orderByDesc('called_at')
            ->limit(5)
            ->get()
            ->map(fn (StudentCall $call): array => [
                'when' => $call->called_at?->timezone(config('app.timezone'))->format('d M, h:i A'),
                'status' => $call->call_status?->label() ?? 'Call',
                'connected' => (bool) $call->call_status?->isConnected(),
                'notes' => filled($call->call_notes) ? $call->call_notes : null,
                'by' => $call->staff?->name,
            ])
            ->all();
    }

    /**
     * Phone list: newly assigned today first, then overdue, then due today.
     *
     * @return array<int, array<string, mixed>>
     */
    public function todayList(): array
    {
        return collect($this->todayLeads)
            ->sortBy(fn (array $lead): int => $this->dayRank($lead))
            ->map(function (array $lead): array {
                $lead['day_label'] = match ($this->dayRank($lead)) {
                    0 => 'New',
                    1 => 'Overdue',
                    2 => 'Due today',
                    default => 'Not called',
                };

                return $lead;
            })
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $lead
     */
    private function dayRank(array $lead): int
    {
        if (! empty($lead['is_new_today'])) {
            return 0;
        }

        if (! empty($lead['is_overdue'])) {
            return 1;
        }

        if (! empty($lead['is_due_today'])) {
            return 2;
        }

        return 3;
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.pages.partials.call-queue')
                ->viewData(fn (): array => [
                    'stats' => $this->stats,
                    'currentLead' => $this->currentLead,
                    'scheduledLeads' => collect($this->scheduledLeads),
                    'todayList' => $this->filteredTodayList(),
                    'allTodayCount' => count($this->todayList()),
                    'mobileFilter' => $this->mobileFilter,
                    'recentCalls' => $this->recentCalls,
                    'dayListPassed' => $this->dayListPassed,
                    'showDayList' => $this->counsellorOnPhoneQueue(),
                    'showLogCallModal' => $this->showLogCallModal,
                    'logCallForm' => $this->logCallForm,
                    'logCallContext' => $this->logCallContext,
                    'logCallStep' => $this->logCallStep,
                    'logCallSteps' => $this->logCallSteps(),
                    'logCallStepError' => $this->logCallStepError,
                    'showCustomFollowUpDate' => $this->showCustomFollowUpDate,
                    'showCustomFollowUpTime' => $this->showCustomFollowUpTime,
                    'logCallModalMode' => 'queue',
                    'logCallLeadName' => $this->currentLead['name'] ?? null,
                    'logCallLeadPhone' => $this->currentLead['mobile_display'] ?? null,
                ]),
        ]);
    }
}
