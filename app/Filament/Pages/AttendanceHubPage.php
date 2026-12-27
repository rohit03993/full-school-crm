<?php

namespace App\Filament\Pages;

use App\Enums\LicenseFeature;
use App\Models\Batch;
use App\Models\Student;
use App\Services\AttendanceHubOverviewService;
use App\Services\Punch\ManualBatchAttendanceService;
use App\Support\AttendanceLeaveReasons;
use App\Support\CrmMenuLabels;
use App\Support\CrmNavigation;
use App\Support\FeatureGate;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Livewire\WithPagination;
use UnitEnum;

class AttendanceHubPage extends Page
{
    use WithPagination;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static ?string $title = 'Attendance';

    protected static ?string $slug = 'attendance-hub';

    protected static ?int $navigationSort = 39;

    protected static string|UnitEnum|null $navigationGroup = CrmNavigation::GROUP_ACADEMICS;

    public string $overviewDate = '';

    /** @var 'all'|'student'|'staff' */
    public string $feedType = 'all';

    public ?int $classDrillBatchId = null;

    /** @var 'present'|'absent'|'leave'|null */
    public ?string $classDrillBucket = null;

    /** @var 'manual'|'leave'|null */
    public ?string $overviewList = null;

    public ?int $leaveStudentId = null;

    public string $leaveFromDate = '';

    public string $leaveToDate = '';

    public ?int $presentStudentId = null;

    public string $presentTime = '';

    public bool $presentNotify = true;

    public string $leaveReasonTag = '';

    public string $leaveReasonCustom = '';

    public static function getNavigationLabel(): string
    {
        return CrmMenuLabels::attendance();
    }

    public static function canAccess(): bool
    {
        if (! FeatureGate::enabled(LicenseFeature::Attendance)) {
            return false;
        }

        return AttendancePage::canAccess() || StaffAttendancePage::canAccess();
    }

    public function mount(): void
    {
        $this->overviewDate = now()->toDateString();
    }

    public function updatedOverviewDate(): void
    {
        $this->closeClassDrill();
        $this->closeOverviewList();
        $this->resetPage();
    }

    public function updatedFeedType(): void
    {
        $this->resetPage();
    }

    public function setFeedType(string $type): void
    {
        if (! in_array($type, ['all', 'student', 'staff'], true)) {
            return;
        }

        $this->feedType = $type;
        $this->resetPage();
    }

    public function getSubheading(): ?string
    {
        return null;
    }

    public function openClassDrill(int $batchId, string $bucket): void
    {
        if (! in_array($bucket, ['present', 'absent', 'leave'], true)) {
            return;
        }

        $this->closeOverviewList();
        $this->classDrillBatchId = $batchId;
        $this->classDrillBucket = $bucket;
        $this->cancelLeaveMark();
        $this->cancelHubPresent();
    }

    public function closeClassDrill(): void
    {
        $this->classDrillBatchId = null;
        $this->classDrillBucket = null;
        $this->cancelLeaveMark();
        $this->cancelHubPresent();
    }

    public function openOverviewList(string $kind): void
    {
        if (! in_array($kind, ['manual', 'leave'], true)) {
            return;
        }

        $this->closeClassDrill();
        $this->overviewList = $kind;
    }

    public function closeOverviewList(): void
    {
        $this->overviewList = null;
    }

    public function startLeaveMark(int $studentId): void
    {
        $this->cancelHubPresent();
        $this->leaveStudentId = $studentId;
        $this->leaveFromDate = now()->toDateString();
        $this->leaveToDate = now()->toDateString();
        $this->leaveReasonTag = AttendanceLeaveReasons::tags()[0] ?? 'Personal work';
        $this->leaveReasonCustom = '';
    }

    public function cancelLeaveMark(): void
    {
        $this->leaveStudentId = null;
        $this->leaveFromDate = '';
        $this->leaveToDate = '';
        $this->leaveReasonTag = '';
        $this->leaveReasonCustom = '';
    }

    public function startHubPresent(int $studentId): void
    {
        if ($this->classDrillBatchId === null || $this->classDrillBucket !== 'absent') {
            return;
        }

        $this->cancelLeaveMark();
        $this->presentStudentId = $studentId;
        $this->presentTime = now()->format('H:i');
        $this->presentNotify = true;
    }

    public function cancelHubPresent(): void
    {
        $this->presentStudentId = null;
        $this->presentTime = '';
        $this->presentNotify = true;
    }

    public function confirmHubPresent(): void
    {
        $user = Auth::user();
        if (! $user || ! AttendancePage::canAccess() || $this->classDrillBatchId === null || $this->classDrillBucket !== 'absent' || $this->presentStudentId === null) {
            return;
        }
        if (! app(\App\Services\BatchStaffAssignmentService::class)->canAccessClass($user, (int) $this->classDrillBatchId)) {
            return;
        }

        $student = Student::query()->find($this->presentStudentId);
        if (! $student) {
            return;
        }

        $notifyParents = $this->presentNotify;

        $result = app(ManualBatchAttendanceService::class)->manualIn(
            $student,
            $this->resolvedDate(),
            $user,
            $this->presentTime,
            $notifyParents,
        );

        if (! $result['ok']) {
            Notification::make()
                ->title('Could not mark present')
                ->body($result['message'])
                ->danger()
                ->send();

            return;
        }

        $this->cancelHubPresent();

        $body = $student->name.': '.$result['message'];
        if ($whatsapp = $result['whatsapp'] ?? null) {
            $body .= ' '.$whatsapp['message'];
        }

        $notification = Notification::make()
            ->title('Marked present (IN)')
            ->body($body)
            ->duration(10000);

        if (! $notifyParents || ($result['whatsapp']['queued'] ?? false) === true) {
            $notification->success();
        } else {
            $notification->warning();
        }

        $notification->send();
    }

    public function confirmHubLeave(): void
    {
        $user = Auth::user();
        if (! $user || ! AttendancePage::canAccess() || $this->classDrillBatchId === null || $this->classDrillBucket !== 'absent' || $this->leaveStudentId === null) {
            return;
        }
        if (! app(\App\Services\BatchStaffAssignmentService::class)->canAccessClass($user, (int) $this->classDrillBatchId)) {
            return;
        }

        $student = Student::query()->find($this->leaveStudentId);
        $batch = Batch::query()->find($this->classDrillBatchId);
        if (! $student || ! $batch) {
            return;
        }

        $reason = AttendanceLeaveReasons::compose($this->leaveReasonTag, $this->leaveReasonCustom);
        $result = app(ManualBatchAttendanceService::class)->markLeaveRange(
            $student,
            filled($this->leaveFromDate) ? $this->leaveFromDate : now()->toDateString(),
            filled($this->leaveToDate) ? $this->leaveToDate : now()->toDateString(),
            $user,
            $reason,
            $batch,
        );

        $notification = Notification::make()
            ->title($result['ok'] ? 'Marked on leave' : 'Could not mark leave')
            ->body($result['message']);

        if ($result['ok']) {
            $notification->success();
        } else {
            $notification->danger();
        }

        $notification->send();

        if ($result['ok']) {
            $this->cancelLeaveMark();
        }
    }

    protected function resolvedDate(): string
    {
        return filled($this->overviewDate)
            ? Carbon::parse($this->overviewDate)->toDateString()
            : now()->toDateString();
    }

    public function content(Schema $schema): Schema
    {
        $date = $this->resolvedDate();
        $overviewService = app(AttendanceHubOverviewService::class);

        $overview = $overviewService->overview($date, Auth::user());
        $feed = $overviewService->feed(
            $date,
            $this->feedType,
            $this->getPage(),
            AttendanceHubOverviewService::FEED_PER_PAGE,
            Auth::user(),
        );

        $classDrill = null;
        if ($this->classDrillBatchId && $this->classDrillBucket) {
            $classDrill = $overviewService->classBucketRoster(
                $this->classDrillBatchId,
                $date,
                $this->classDrillBucket,
                Auth::user(),
            );
        }

        $overviewList = $this->overviewList
            ? $overviewService->overviewStudentList($date, $this->overviewList, Auth::user())
            : null;

        $cards = [];

        if (AttendancePage::canAccess()) {
            $cards[] = [
                'title' => 'Students — live punches',
                'description' => 'Biometric / Face IN–OUT for today\'s classes. Student Roll No. = device PIN.',
                'url' => AttendancePage::getUrl(['mode' => 'live']),
                'badge' => 'Students',
                'tone' => 'primary',
            ];
            $cards[] = [
                'title' => 'Students — manual batch',
                'description' => 'Mark a class section by hand when the machine is not used.',
                'url' => AttendancePage::getUrl(['mode' => 'manual']),
                'badge' => 'Students',
            ];
        }

        if (StaffAttendancePage::canAccess()) {
            $cards[] = [
                'title' => 'Staff attendance',
                'description' => 'IN/OUT for teachers and office staff. Staff ID = device PIN = Face ID.',
                'url' => StaffAttendancePage::getUrl(),
                'badge' => 'Staff',
            ];
        }

        return $schema->components([
            View::make('filament.pages.partials.attendance-hub-overview')
                ->viewData([
                    'overview' => $overview,
                    'feed' => $feed,
                    'feedType' => $this->feedType,
                    'cards' => $cards,
                    'classDrill' => $classDrill,
                    'overviewList' => $overviewList,
                    'leaveStudentId' => $this->leaveStudentId,
                    'leaveFromDate' => $this->leaveFromDate,
                    'leaveToDate' => $this->leaveToDate,
                    'presentStudentId' => $this->presentStudentId,
                    'leaveReasonTag' => $this->leaveReasonTag,
                    'leaveReasonCustom' => $this->leaveReasonCustom,
                    'leaveTags' => AttendanceLeaveReasons::tags(),
                ]),
        ]);
    }
}
