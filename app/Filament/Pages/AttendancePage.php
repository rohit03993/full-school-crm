<?php

namespace App\Filament\Pages;

use App\Enums\AttendanceStatus;
use App\Enums\CrmPermission;
use App\Enums\LicenseFeature;
use App\Filament\Concerns\FinishesAttendanceSave;
use App\Models\Batch;
use App\Models\BatchStudent;
use App\Models\Enrollment;
use App\Models\Student;
use App\Services\AttendanceService;
use App\Services\BatchStaffAssignmentService;
use App\Services\Punch\LivePunchDashboardService;
use App\Services\Punch\ManualBatchAttendanceService;
use App\Services\Punch\PunchAttendanceProcessor;
use App\Services\Punch\PunchBatchRosterService;
use App\Support\CrmAccess;
use App\Support\CrmMenuLabels;
use App\Support\CrmNavigation;
use App\Support\AttendanceLeaveReasons;
use App\Support\FeatureGate;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Alignment;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

class AttendancePage extends Page
{
    use FinishesAttendanceSave;

    protected static bool $shouldRegisterNavigation = false;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static ?string $navigationLabel = null;

    protected static ?string $title = null;

    public static function getNavigationLabel(): string
    {
        return CrmMenuLabels::attendance();
    }

    public function getTitle(): string
    {
        return CrmMenuLabels::attendance();
    }

    protected static ?int $navigationSort = 39;

    protected static string|UnitEnum|null $navigationGroup = CrmNavigation::GROUP_ACADEMICS;

    /** @var 'live'|'manual' */
    public string $viewMode = 'live';

    /**
     * @var array{
     *     date: ?string,
     *     batch_id: ?int,
     *     roll: ?string,
     *     name: ?string,
     *     state: ?string,
     * }
     */
    public array $filters = [
        'date' => null,
        'batch_id' => null,
        'roll' => null,
        'name' => null,
        'state' => null,
    ];

    /** @var array<string, mixed> */
    public array $dashboard = [
        'stats' => ['total' => 0, 'inside' => 0, 'out' => 0, 'staff_hidden' => 0],
        'rows' => [],
    ];

    public bool $punchTableReady = false;

    public ?string $lastRefreshedAt = null;

    public string $quickSearch = '';

    public ?string $highlightRoll = null;

    /** @var array<string, mixed> */
    public array $batchRoster = [
        'enabled' => false,
        'batch_name' => null,
        'present' => [],
        'absent' => [],
        'counts' => ['total' => 0, 'present' => 0, 'absent' => 0],
    ];

    /**
     * @var array<int, string>
     */
    public array $marks = [];

    /**
     * @var array<int, array{status?: ?string, checked_in_at: ?string, checked_out_at: ?string, is_inside: bool, can_in?: bool, can_out?: bool, visit_count?: int, pairs?: list<array<string, mixed>>, punch_source?: ?string, marked_by_name?: ?string, source_label?: string}>
     */
    public array $attendanceSnapshot = [];

    public bool $rosterLoaded = false;

    public bool $showLeaveModal = false;

    public ?int $leaveStudentId = null;

    public string $leaveStudentName = '';

    public string $leaveTag = '';

    public string $leaveCustomReason = '';

    public string $leaveFromDate = '';

    public string $leaveToDate = '';

    public bool $showPresentModal = false;

    public ?int $presentStudentId = null;

    public string $presentStudentName = '';

    public string $presentTime = '';

    public bool $presentNotify = true;

    public bool $presentBulk = false;

    public int $presentBulkCount = 0;

    /**
     * @var Collection<int, BatchStudent>
     */
    public Collection $roster;

    public static function canAccess(): bool
    {
        if (! FeatureGate::enabled(LicenseFeature::Attendance)) {
            return false;
        }

        return CrmAccess::can(Auth::user(), CrmPermission::AttendanceMark);
    }

    protected function classAssignments(): BatchStaffAssignmentService
    {
        return app(BatchStaffAssignmentService::class);
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    protected function liveBatchOptions(): array
    {
        return app(LivePunchDashboardService::class)->activeBatchOptions(
            $this->classAssignments()->limitedBatchIdsFor(Auth::user()),
        );
    }

    protected function dropDisallowedClassFilter(): void
    {
        $batchId = filled($this->filters['batch_id'] ?? null) ? (int) $this->filters['batch_id'] : 0;

        if ($batchId > 0 && ! $this->classAssignments()->canAccessClass(Auth::user(), $batchId)) {
            $this->filters['batch_id'] = null;
        }
    }

    protected function assertSelectedClassAllowed(): void
    {
        $batchId = filled($this->filters['batch_id'] ?? null) ? (int) $this->filters['batch_id'] : 0;

        if ($batchId < 1) {
            return;
        }

        abort_unless($this->classAssignments()->canAccessClass(Auth::user(), $batchId), 403);
    }

    public function getSubheading(): ?string
    {
        return null;
    }

    public function mount(LivePunchDashboardService $dashboard): void
    {
        $this->filters['date'] = now()->toDateString();
        $this->roster = new Collection;

        if (request()->query('mode') === 'manual') {
            $this->viewMode = 'manual';
        }

        if ($batchId = request()->integer('batch_id')) {
            $this->filters['batch_id'] = $batchId;
        }

        $this->dropDisallowedClassFilter();

        if ($this->viewMode === 'manual') {
            $this->loadRoster();
        } else {
            $this->refreshDashboard($dashboard);
        }
    }

    public function switchMode(string $mode): void
    {
        $this->viewMode = $mode === 'manual' ? 'manual' : 'live';

        if ($this->viewMode === 'manual') {
            $this->loadRoster();
        } else {
            $this->refreshDashboard();
        }
    }

    public function refreshDashboard(?LivePunchDashboardService $dashboard = null, ?PunchAttendanceProcessor $processor = null): void
    {
        $dashboard ??= app(LivePunchDashboardService::class);

        if ($processor) {
            $processor->processPending();
        } elseif ($dashboard->punchTableReady()) {
            app(PunchAttendanceProcessor::class)->processPending();
        }

        $this->punchTableReady = $dashboard->punchTableReady();
        $this->dropDisallowedClassFilter();
        $allowedBatchIds = $this->classAssignments()->limitedBatchIdsFor(Auth::user());
        $this->dashboard = $dashboard->dashboardForDate(
            $this->filters['date'] ?? now()->toDateString(),
            filled($this->filters['batch_id'] ?? null) ? (int) $this->filters['batch_id'] : null,
            filled($this->filters['roll'] ?? null) ? (string) $this->filters['roll'] : null,
            filled($this->filters['name'] ?? null) ? (string) $this->filters['name'] : null,
            filled($this->filters['state'] ?? null) ? (string) $this->filters['state'] : null,
            $allowedBatchIds,
        );

        $this->lastRefreshedAt = now()->format('H:i:s');

        $batchId = filled($this->filters['batch_id'] ?? null) ? (int) $this->filters['batch_id'] : null;

        $this->batchRoster = $batchId
            ? app(PunchBatchRosterService::class)->rosterForBatch($batchId, $this->filters['date'] ?? now()->toDateString())
            : [
                'enabled' => false,
                'batch_name' => null,
                'present' => [],
                'absent' => [],
                'counts' => ['total' => 0, 'present' => 0, 'absent' => 0],
            ];
    }

    /** Called by wire:poll — keep signature free of DI so Livewire polling is reliable. */
    public function pollLiveDashboard(): void
    {
        if ($this->viewMode !== 'live') {
            return;
        }

        $this->refreshDashboard();
    }

    public function searchAndFocus(PunchBatchRosterService $roster): void
    {
        $term = trim($this->quickSearch);

        if ($term === '') {
            $this->highlightRoll = null;

            return;
        }

        $batchId = filled($this->filters['batch_id'] ?? null) ? (int) $this->filters['batch_id'] : null;

        if ($this->classAssignments()->shouldLimitToAssignedClasses(Auth::user()) && $batchId === null) {
            Notification::make()
                ->title('Pick your class first')
                ->body('You can search only inside a class assigned to you.')
                ->warning()
                ->send();

            return;
        }

        $result = $roster->findByQuickSearch(
            $term,
            $this->filters['date'] ?? now()->toDateString(),
            $batchId,
        );

        if ($result['roll']) {
            $this->highlightRoll = $result['roll'];
            $this->filters['roll'] = null;
            $this->filters['name'] = null;
            $this->filters['state'] = null;
            $this->refreshDashboard();

            return;
        }

        Notification::make()
            ->title('No match found')
            ->body(CrmAccess::canViewStudentMobile(Auth::user())
                ? 'Try roll number, 10-digit mobile, or part of the student name.'
                : 'Try roll number or part of the student name.')
            ->warning()
            ->send();
    }

    public function clearQuickSearch(): void
    {
        $this->quickSearch = '';
        $this->highlightRoll = null;
        $this->filters['roll'] = null;
        $this->filters['name'] = null;
        $this->refreshDashboard();
    }

    public function filterByState(?string $state = null): void
    {
        $normalized = $state === '' ? null : $state;
        $current = filled($this->filters['state'] ?? null) ? (string) $this->filters['state'] : null;

        $this->filters['state'] = ($current === $normalized) ? null : $normalized;
        $this->refreshDashboard();
    }

    public function updatedFilters(LivePunchDashboardService $dashboard): void
    {
        if ($this->viewMode === 'manual') {
            $this->rosterLoaded = false;
            $this->marks = [];
            $this->loadRoster();

            return;
        }

        $this->refreshDashboard($dashboard);
    }

    public function loadRoster(): void
    {
        $batchId = $this->filters['batch_id'] ?? null;
        $date = $this->filters['date'] ?? null;

        if (! $batchId || ! $date) {
            $this->roster = new Collection;
            $this->marks = [];
            $this->attendanceSnapshot = [];
            $this->rosterLoaded = false;

            return;
        }

        $this->assertSelectedClassAllowed();

        $batch = Batch::query()->find($batchId);

        if (! $batch) {
            Notification::make()
                ->title('Batch not found')
                ->body('The selected batch is no longer available.')
                ->warning()
                ->send();

            $this->rosterLoaded = false;

            return;
        }

        $this->rosterLoaded = true;

        $this->roster = BatchStudent::query()
            ->where('batch_students.batch_id', $batch->id)
            ->where('batch_students.is_active', true)
            ->join('students', 'students.id', '=', 'batch_students.student_id')
            ->orderBy('students.name')
            ->select('batch_students.*')
            ->with(['student.activeEnrollment'])
            ->get();

        $attendance = app(AttendanceService::class);
        $existing = $attendance->marksForBatchDate($batch, $date);
        $this->attendanceSnapshot = $attendance->punchSnapshotForBatchDate($batch, $date);

        $this->marks = [];

        foreach ($this->roster as $row) {
            if (isset($existing[$row->student_id])) {
                $this->marks[$row->student_id] = $existing[$row->student_id];
            }
        }
    }

    public function checkInAllStudents(ManualBatchAttendanceService $manualBatch): void
    {
        $date = $this->filters['date'] ?? null;

        if (! $date || $this->roster->isEmpty()) {
            Notification::make()->title('Load students first')->warning()->send();

            return;
        }

        $checkedIn = 0;
        $failed = 0;
        $whatsappQueued = 0;

        $resolvedTime = $manualBatch->normalizeManualInTime($this->presentTime);
        if (! $resolvedTime['ok']) {
            Notification::make()
                ->title('Cannot check in')
                ->body($resolvedTime['message'])
                ->warning()
                ->send();

            return;
        }

        foreach ($this->roster as $row) {
            $student = $row->student;

            if (! $student) {
                continue;
            }

            if (! ($this->attendanceSnapshot[$student->id]['can_in'] ?? true)) {
                continue;
            }

            // Still absent for the day — only auto check-in students with no punches yet.
            if (($this->attendanceSnapshot[$student->id]['visit_count'] ?? 0) > 0) {
                continue;
            }

            $result = $manualBatch->manualIn(
                $student,
                $date,
                Auth::user(),
                $resolvedTime['time'],
                $this->presentNotify,
            );

            if ($result['ok']) {
                $checkedIn++;
                $this->marks[$student->id] = AttendanceStatus::Present->value;

                if (($result['whatsapp']['queued'] ?? false) === true) {
                    $whatsappQueued++;
                }
            } else {
                $failed++;
            }
        }

        $this->loadRoster();

        $body = "{$checkedIn} student(s) checked in.";

        if ($whatsappQueued > 0) {
            $body .= " {$whatsappQueued} parent WhatsApp queued.";
        }

        if ($failed > 0) {
            $body .= " {$failed} could not check in (missing roll number?).";
        }

        if ($checkedIn === 0 && $failed > 0) {
            Notification::make()
                ->title('No students checked in')
                ->body($body.' Manual attendance is today only if the date filter is in the past.')
                ->warning()
                ->send();

            return;
        }

        Notification::make()
            ->title($checkedIn > 0 ? 'Bulk check-in complete' : 'No students checked in')
            ->body($body)
            ->success()
            ->send();

        $this->closePresentModal();
    }

    public function markAllPresent(): void
    {
        foreach ($this->roster as $row) {
            $this->marks[$row->student_id] = AttendanceStatus::Present->value;
        }
    }

    public function saveAttendance(ManualBatchAttendanceService $manualBatch, array $marks = []): void
    {
        if ($marks !== []) {
            $this->marks = $this->normalizeStatusMarksFromClient($marks);
        }

        $batchId = $this->filters['batch_id'] ?? null;
        $date = $this->filters['date'] ?? null;

        if (! $batchId || ! $date) {
            Notification::make()
                ->title('Select batch and date')
                ->warning()
                ->send();

            return;
        }

        $this->assertSelectedClassAllowed();

        $batch = Batch::query()->find($batchId);

        if (! $batch) {
            Notification::make()
                ->title('Batch not found')
                ->body('The selected batch is no longer available.')
                ->warning()
                ->send();

            return;
        }

        try {
            $stats = $manualBatch->save($batch, $date, $this->marks, Auth::user());
        } catch (\Illuminate\Validation\ValidationException $exception) {
            Notification::make()
                ->title('Cannot save attendance')
                ->body(collect($exception->errors())->flatten()->first() ?: 'Manual attendance is today only.')
                ->warning()
                ->send();

            return;
        }

        $body = "{$stats['saved']} record(s) saved for {$batch->name} · ".$this->formatAttendanceDate($date);

        if ($stats['in_punches'] > 0) {
            $body .= " · {$stats['in_punches']} check-in (IN).";
        }

        if ($stats['whatsapp_queued'] > 0) {
            $body .= " · {$stats['whatsapp_queued']} parent WhatsApp queued.";
        }

        if ($stats['whatsapp_skipped'] > 0) {
            $body .= " · {$stats['whatsapp_skipped']} WhatsApp not sent (check Settings, mobile, or template).";
        }

        if ($stats['no_roll'] > 0) {
            $body .= " · {$stats['no_roll']} marked present without roll — add enrollment number for IN/WhatsApp.";
        }

        Notification::make()
            ->title('Attendance saved')
            ->body($body)
            ->success()
            ->duration(10000)
            ->send();

        $this->loadRoster();
    }

    public function markManualInForStudent(int $studentId): void
    {
        $student = Student::query()->find($studentId);

        if (! $student) {
            Notification::make()->title('Student not found')->danger()->send();

            return;
        }

        if (! ($this->attendanceSnapshot[$studentId]['can_in'] ?? false)) {
            Notification::make()
                ->title('Cannot check in')
                ->body('Already inside. Mark OUT first.')
                ->warning()
                ->send();

            return;
        }

        $this->startPresentConfirm($studentId);
    }

    public function startPresentConfirm(int $studentId): void
    {
        $student = Student::query()->find($studentId);

        if (! $student) {
            Notification::make()->title('Student not found')->danger()->send();

            return;
        }

        $this->closeLeaveModal();
        $this->presentStudentId = $studentId;
        $this->presentStudentName = $student->name;
        $this->presentTime = now()->format('H:i');
        $this->presentNotify = true;
        $this->presentBulk = false;
        $this->presentBulkCount = 0;
        $this->showPresentModal = true;
    }

    public function startBulkManualIn(): void
    {
        $this->closeLeaveModal();
        $this->presentStudentId = null;
        $this->presentStudentName = '';
        $this->presentTime = now()->format('H:i');
        $this->presentNotify = true;
        $this->presentBulk = true;
        $this->presentBulkCount = $this->remainingCheckInCount();
        $this->showPresentModal = true;
    }

    public function closePresentModal(): void
    {
        $this->showPresentModal = false;
        $this->presentStudentId = null;
        $this->presentStudentName = '';
        $this->presentTime = '';
        $this->presentNotify = true;
        $this->presentBulk = false;
        $this->presentBulkCount = 0;
    }

    public function confirmManualIn(ManualBatchAttendanceService $manualBatch): void
    {
        if ($this->presentBulk) {
            $this->checkInAllStudents($manualBatch);

            return;
        }

        $date = $this->filters['date'] ?? now()->toDateString();
        $student = $this->presentStudentId ? Student::query()->find($this->presentStudentId) : null;

        if (! $student) {
            Notification::make()->title('Student not found')->danger()->send();
            $this->closePresentModal();

            return;
        }

        $notifyParents = $this->presentNotify;
        $result = $manualBatch->manualIn($student, $date, Auth::user(), $this->presentTime, $notifyParents);

        if (! $result['ok']) {
            Notification::make()
                ->title('Cannot check in')
                ->body($result['message'])
                ->warning()
                ->send();

            return;
        }

        $this->marks[$student->id] = AttendanceStatus::Present->value;
        $this->loadRoster();
        $this->closePresentModal();
        $this->notifyManualPunchResult('Check-in (IN) saved', $student->name, $result, $notifyParents);
    }

    protected function remainingCheckInCount(): int
    {
        $count = 0;

        foreach ($this->roster as $row) {
            $student = $row->student;

            if (! $student) {
                continue;
            }

            if (! ($this->attendanceSnapshot[$student->id]['can_in'] ?? true)) {
                continue;
            }

            if (($this->attendanceSnapshot[$student->id]['visit_count'] ?? 0) > 0) {
                continue;
            }

            $count++;
        }

        return $count;
    }

    public function markManualOutForStudent(
        ManualBatchAttendanceService $manualBatch,
        int $studentId,
    ): void {
        $date = $this->filters['date'] ?? now()->toDateString();
        $student = Student::query()->find($studentId);

        if (! $student) {
            Notification::make()->title('Student not found')->danger()->send();

            return;
        }

        $result = $manualBatch->manualOut($student, $date, Auth::user());

        if (! $result['ok']) {
            Notification::make()
                ->title('Cannot check out')
                ->body($result['message'])
                ->warning()
                ->send();

            return;
        }

        $this->loadRoster();
        $this->notifyManualPunchResult('Check-out (OUT) saved', $student->name, $result);
    }

    public function openLeaveModal(int $studentId): void
    {
        $student = Student::query()->find($studentId);

        if (! $student) {
            Notification::make()->title('Student not found')->danger()->send();

            return;
        }

        if (! ($this->attendanceSnapshot[$studentId]['can_leave'] ?? false)) {
            Notification::make()
                ->title('Cannot mark Leave')
                ->body('Leave is only for students who did not attend today (no IN punch).')
                ->warning()
                ->send();

            return;
        }

        $this->leaveStudentId = $studentId;
        $this->leaveStudentName = $student->name;
        $this->leaveTag = '';
        $this->leaveCustomReason = '';
        $this->leaveFromDate = now()->toDateString();
        $this->leaveToDate = now()->toDateString();

        $existingReason = trim((string) ($this->attendanceSnapshot[$studentId]['leave_reason'] ?? ''));
        if ($existingReason !== '') {
            foreach (AttendanceLeaveReasons::tags() as $tag) {
                if (strcasecmp($existingReason, $tag) === 0) {
                    $this->leaveTag = $tag;
                    break;
                }
                $prefix = $tag.' — ';
                if (str_starts_with($existingReason, $prefix)) {
                    $this->leaveTag = $tag;
                    $this->leaveCustomReason = trim(substr($existingReason, strlen($prefix)));
                    break;
                }
            }
            if ($this->leaveTag === '') {
                $this->leaveCustomReason = $existingReason;
            }
        }

        $this->showLeaveModal = true;
    }

    public function closeLeaveModal(): void
    {
        $this->showLeaveModal = false;
        $this->leaveStudentId = null;
        $this->leaveStudentName = '';
        $this->leaveTag = '';
        $this->leaveCustomReason = '';
        $this->leaveFromDate = '';
        $this->leaveToDate = '';
    }

    public function selectLeaveTag(string $tag): void
    {
        $this->leaveTag = $this->leaveTag === $tag ? '' : $tag;
    }

    public function confirmLeave(ManualBatchAttendanceService $manualBatch): void
    {
        if (! $this->leaveStudentId) {
            $this->closeLeaveModal();

            return;
        }

        $reason = AttendanceLeaveReasons::compose($this->leaveTag, $this->leaveCustomReason);

        if ($reason === '') {
            Notification::make()
                ->title('Leave reason required')
                ->body('Pick a tag or type a custom reason.')
                ->warning()
                ->send();

            return;
        }

        $student = Student::query()->find($this->leaveStudentId);
        $batchId = filled($this->filters['batch_id'] ?? null) ? (int) $this->filters['batch_id'] : null;
        $batch = $batchId ? Batch::query()->find($batchId) : null;

        if (! $student) {
            Notification::make()->title('Student not found')->danger()->send();
            $this->closeLeaveModal();

            return;
        }

        $result = $manualBatch->markLeaveRange(
            $student,
            filled($this->leaveFromDate) ? $this->leaveFromDate : now()->toDateString(),
            filled($this->leaveToDate) ? $this->leaveToDate : now()->toDateString(),
            Auth::user(),
            $reason,
            $batch,
        );

        if (! $result['ok']) {
            Notification::make()
                ->title('Cannot mark Leave')
                ->body($result['message'])
                ->warning()
                ->send();

            return;
        }

        $this->marks[$student->id] = AttendanceStatus::Leave->value;
        $this->closeLeaveModal();
        $this->loadRoster();

        Notification::make()
            ->title('Marked on Leave')
            ->body("{$student->name}: {$result['message']}")
            ->success()
            ->send();
    }

    public function markAbsentForStudent(
        ManualBatchAttendanceService $manualBatch,
        int $studentId,
    ): void {
        $date = $this->filters['date'] ?? now()->toDateString();
        $student = Student::query()->find($studentId);
        $batchId = filled($this->filters['batch_id'] ?? null) ? (int) $this->filters['batch_id'] : null;
        $batch = $batchId ? Batch::query()->find($batchId) : null;

        if (! $student) {
            Notification::make()->title('Student not found')->danger()->send();

            return;
        }

        $result = $manualBatch->markAbsent($student, $date, Auth::user(), $batch);

        if (! $result['ok']) {
            Notification::make()
                ->title('Cannot mark Absent')
                ->body($result['message'])
                ->warning()
                ->send();

            return;
        }

        $this->marks[$studentId] = AttendanceStatus::Absent->value;
        $this->loadRoster();

        $body = $student->name;
        $whatsapp = $result['whatsapp'] ?? null;
        $extra = is_array($whatsapp) ? trim((string) ($whatsapp['message'] ?? '')) : '';

        if ($extra !== '') {
            $body .= ' '.$extra;
        }

        $notification = Notification::make()
            ->title('Marked Absent')
            ->body($body);

        if ($extra !== '' && ($whatsapp['queued'] ?? false) !== true) {
            $notification->warning()->send();

            return;
        }

        $notification->success()->send();
    }

    /**
     * @param  array{ok: bool, message: string, whatsapp: array{queued: bool, message: string}|null}  $result
     */
    private function notifyManualPunchResult(string $title, string $studentName, array $result, bool $notifyParents = true): void
    {
        $body = "{$studentName}: {$result['message']}";

        if ($whatsapp = $result['whatsapp'] ?? null) {
            $body .= ' '.$whatsapp['message'];
        }

        $notification = Notification::make()
            ->title($title)
            ->body($body)
            ->duration(10000);

        if (! $notifyParents || ($result['whatsapp']['queued'] ?? false) === true) {
            $notification->success()->send();

            return;
        }

        $notification->warning()->send();
    }

    public function markManualPunch(
        PunchAttendanceProcessor $processor,
        LivePunchDashboardService $dashboard,
        string $roll,
        string $state,
        ?string $time = null,
    ): void {
        $roll = strtoupper(trim($roll));
        $date = $this->filters['date'] ?? now()->toDateString();
        $time = $time ?: now()->format('H:i:s');

        $enrollment = Enrollment::query()
            ->where('is_active', true)
            ->whereRaw('UPPER(enrollment_number) = ?', [$roll])
            ->with('student')
            ->first();

        if (! $enrollment?->student) {
            Notification::make()
                ->title('Student not found')
                ->body("No active enrollment for roll {$roll}.")
                ->danger()
                ->send();

            return;
        }

        $result = $processor->handleManualPunch(
            $enrollment->student,
            $roll,
            $date,
            $time,
            $state,
            Auth::user(),
        );

        if ($this->viewMode === 'live') {
            $this->refreshDashboard($dashboard);
        } else {
            $this->loadRoster();
        }

        $this->notifyManualPunchResult(
            'Manual punch saved',
            $enrollment->student->name,
            [
                'ok' => true,
                'message' => "{$state} recorded at {$time}.",
                'whatsapp' => $result['whatsapp'],
            ],
        );
    }

    protected function formatAttendanceDate(string $date): string
    {
        return Carbon::parse($date)->format('d M Y');
    }

    public function liveFiltersForm(Schema $schema): Schema
    {
        return $schema
            ->statePath('filters')
            ->columns([
                'default' => 1,
                'sm' => 2,
                'lg' => 3,
                'xl' => 5,
            ])
            ->components([
                DatePicker::make('date')
                    ->label('Date')
                    ->required()
                    ->maxDate(now())
                    ->native(false),
                Select::make('batch_id')
                    ->label('Batch')
                    ->options(fn (): array => collect($this->liveBatchOptions())->mapWithKeys(
                        fn (array $batch): array => [$batch['id'] => $batch['name']],
                    )->all())
                    ->searchable()
                    ->placeholder(fn (): string => $this->classAssignments()->shouldLimitToAssignedClasses(Auth::user())
                        ? 'My classes'
                        : 'All batches')
                    ->nullable()
                    ->native(false),
                TextInput::make('roll')
                    ->label('Roll no.')
                    ->placeholder('Filter roll'),
                TextInput::make('name')
                    ->label('Student name')
                    ->placeholder('Filter name'),
                Select::make('state')
                    ->label('Status')
                    ->options([
                        '' => 'All statuses',
                        'IN' => 'Inside',
                        'OUT' => 'Checked out',
                    ])
                    ->native(false),
            ]);
    }

    public function manualFiltersForm(Schema $schema): Schema
    {
        return $schema
            ->statePath('filters')
            ->columns([
                'default' => 1,
                'md' => 2,
            ])
            ->components([
                Select::make('batch_id')
                    ->label('Batch')
                    ->options(fn (): array => $this->classAssignments()->activeBatchOptionsFor(Auth::user()))
                    ->searchable()
                    ->required()
                    ->native(false),
                DatePicker::make('date')
                    ->label('Date')
                    ->required()
                    ->minDate(now()->startOfDay())
                    ->maxDate(now())
                    ->helperText('Manual attendance is today only — backdating is blocked.')
                    ->native(false),
            ]);
    }

    public function getLiveFiltersFormComponent(): Component
    {
        return Form::make([EmbeddedSchema::make('liveFiltersForm')])
            ->id('attendanceLiveFilters');
    }

    public function getManualFiltersFormComponent(): Component
    {
        return Form::make([EmbeddedSchema::make('manualFiltersForm')])
            ->id('attendanceManualFilters')
            ->livewireSubmitHandler('loadRoster')
            ->footer([
                Actions::make([
                    \Filament\Actions\Action::make('loadRoster')
                        ->label('Load Students')
                        ->icon(Heroicon::OutlinedArrowPath)
                        ->action('loadRoster'),
                ])
                    ->alignment(Alignment::Start)
                    ->fullWidth(),
            ]);
    }

    public function getFooter(): ?\Illuminate\Contracts\View\View
    {
        if ($this->viewMode !== 'live') {
            return null;
        }

        return view('filament.pages.partials.attendance-live-poll', [
            'viewMode' => $this->viewMode,
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.pages.partials.attendance-mode-toggle')
                ->viewData(fn (): array => [
                    'viewMode' => $this->viewMode,
                    'lastRefreshedAt' => $this->lastRefreshedAt,
                    'punchTableReady' => $this->punchTableReady,
                ]),
            Section::make('Filters')
                ->icon(Heroicon::OutlinedAdjustmentsHorizontal)
                ->schema([
                    $this->getLiveFiltersFormComponent(),
                ])
                ->compact()
                ->visible(fn (): bool => $this->viewMode === 'live'),
            View::make('filament.pages.partials.live-punch-dashboard')
                ->viewData(fn (): array => [
                    'punchTableReady' => $this->punchTableReady,
                    'dashboard' => $this->dashboard,
                    'batchRoster' => $this->batchRoster,
                    'selectedDate' => $this->filters['date'] ?? now()->toDateString(),
                    'selectedDateLabel' => Carbon::parse($this->filters['date'] ?? now())->format('d M Y'),
                    'lastRefreshedAt' => $this->lastRefreshedAt,
                    'activeStateFilter' => filled($this->filters['state'] ?? null) ? (string) $this->filters['state'] : null,
                    'highlightRoll' => $this->highlightRoll,
                    'quickSearch' => $this->quickSearch,
                    'staffAttendanceUrl' => StaffAttendancePage::canAccess() ? StaffAttendancePage::getUrl() : null,
                ])
                ->visible(fn (): bool => $this->viewMode === 'live'),
            Section::make('Batch & date')
                ->icon(Heroicon::OutlinedCalendarDays)
                ->schema([
                    $this->getManualFiltersFormComponent(),
                ])
                ->compact()
                ->visible(fn (): bool => $this->viewMode === 'manual'),
            View::make('filament.pages.partials.batch-attendance-roster')
                ->viewData(fn (): array => [
                    'rosterLoaded' => $this->rosterLoaded,
                    'roster' => $this->roster,
                    'attendanceSnapshot' => $this->attendanceSnapshot,
                ])
                ->visible(fn (): bool => $this->viewMode === 'manual'),
        ]);
    }
}
