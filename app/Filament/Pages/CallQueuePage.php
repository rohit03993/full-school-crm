<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\HandlesLogCallModal;
use App\Enums\CrmPermission;
use App\Enums\LicenseFeature;
use App\Enums\StaffJobRole;
use App\Models\Student;
use App\Support\CrmAccess;
use App\Support\FeatureGate;
use App\Services\CallLogService;
use App\Services\CallQueueService;
use App\Support\CrmHint;
use App\Support\CrmMenuLabels;
use App\Support\CrmNavigation;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

class CallQueuePage extends Page
{
    use HandlesLogCallModal;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedPhone;

    protected static ?string $navigationLabel = null;

    protected static ?string $title = null;

    protected static ?int $navigationSort = 10;

    public static function getNavigationLabel(): string
    {
        return CrmMenuLabels::callQueue();
    }

    public function getTitle(): string
    {
        return CrmMenuLabels::callQueue();
    }

    protected static string|UnitEnum|null $navigationGroup = CrmNavigation::GROUP_CALLS;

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

        $this->currentStudentId = $current?->id;
        $this->currentLead = $current ? $queue->leadPayload($current) : null;
        $this->scheduledLeads = $queue->scheduledQueue($staff, 15)
            ->map(fn (Student $student): array => $queue->leadPayload($student))
            ->values()
            ->all();
    }

    public function skipLead(CallQueueService $queue): void
    {
        $students = $queue->dueQueue(Auth::user());
        $foundCurrent = false;

        foreach ($students as $student) {
            if ($foundCurrent) {
                $this->currentStudentId = $student->id;
                $this->showLogCallModal = false;
                $this->refreshQueue($queue);

                return;
            }

            if ((int) $student->id === (int) $this->currentStudentId) {
                $foundCurrent = true;
            }
        }

        $this->currentStudentId = null;
        $this->currentLead = null;
        $this->showLogCallModal = false;
        $this->stats = $queue->todayStats(Auth::user());

        Notification::make()
            ->title('Queue complete')
            ->body('No more leads in today\'s call queue.')
            ->success()
            ->send();
    }

    public function submitLogCall(CallLogService $callLog, CallQueueService $queue): void
    {
        if (! $this->currentStudentId) {
            return;
        }

        $student = Student::query()->findOrFail($this->currentStudentId);

        if (! $this->persistLogCall($student, $callLog)) {
            return;
        }

        $this->showLogCallModal = false;
        $this->resetLogCallForm();

        Notification::make()
            ->title('Call logged')
            ->success()
            ->send();

        $this->currentStudentId = null;
        $this->refreshQueue($queue);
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
                    'todayList' => $this->todayList(),
                    'showDayList' => in_array(StaffJobRole::Counsellor->value, CrmAccess::jobRoleNamesFor(Auth::user()), true),
                    'showLogCallModal' => $this->showLogCallModal,
                    'logCallForm' => $this->logCallForm,
                    'logCallContext' => $this->logCallContext,
                    'logCallModalMode' => 'queue',
                    'logCallLeadName' => $this->currentLead['name'] ?? null,
                    'logCallLeadPhone' => $this->currentLead['mobile_display'] ?? null,
                ]),
        ]);
    }
}
