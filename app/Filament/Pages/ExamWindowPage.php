<?php

namespace App\Filament\Pages;

use App\Enums\CrmPermission;
use App\Enums\ExamWindowStatus;
use App\Enums\LicenseFeature;
use App\Filament\Pages\TestMarksReviewPage;
use App\Models\ExamWindow;
use App\Services\ExamWindowService;
use App\Support\ClassSectionLabel;
use App\Support\CrmAccess;
use App\Support\CrmHint;
use App\Support\CrmMenuLabels;
use App\Support\FeatureGate;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class ExamWindowPage extends Page
{
    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = null;

    protected static ?string $slug = 'exam-window';

    public ?int $windowId = null;

    public ?ExamWindow $window = null;

    public static function canAccess(): bool
    {
        if (! FeatureGate::enabled(LicenseFeature::Marks)) {
            return false;
        }

        return CrmAccess::canAny(
            Auth::user(),
            CrmPermission::AcademicsManage,
            CrmPermission::MarksImport,
        );
    }

    public function mount(): void
    {
        $id = request()->query('window');

        if (! filled($id)) {
            $this->redirect(ExamWindowsPage::getUrl());

            return;
        }

        $this->windowId = (int) $id;
        $this->refreshWindow();
        $this->abortUnlessAssignedSubject();
    }

    public function getTitle(): string
    {
        return $this->window?->test_name ?? 'Exam progress';
    }

    public function getSubheading(): ?string
    {
        return CrmHint::text('exam_windows.detail');
    }

    protected function getHeaderActions(): array
    {
        $actions = [];

        if ($this->window && CrmAccess::can(Auth::user(), CrmPermission::MarksImport)) {
            $actions[] = Action::make('enterWholeClassMarks')
                ->label('Enter whole class marks')
                ->icon(Heroicon::OutlinedTableCells)
                ->color('primary')
                ->url(TestMarksReviewPage::getUrl([
                    'group' => $this->window->test_key,
                    'bulk' => 1,
                ]));
        }

        $actions[] = Action::make('back')
            ->label('Back to '.CrmMenuLabels::examResults())
            ->url(\App\Filament\Resources\ActivitySessions\ActivitySessionResource::getUrl('index'))
            ->color('gray');

        return $actions;
    }

    public function openForTeachers(ExamWindowService $service): void
    {
        abort_unless($this->window, 404);

        try {
            $service->open($this->window, Auth::user());
            $this->refreshWindow();
            Notification::make()->title('Opened for teachers')->success()->send();
        } catch (ValidationException $exception) {
            Notification::make()
                ->title('Could not open')
                ->body(collect($exception->errors())->flatten()->first())
                ->danger()
                ->send();
        }
    }

    public function submitForApproval(ExamWindowService $service): void
    {
        abort_unless($this->window, 404);

        try {
            $service->submit($this->window, Auth::user());
            $this->refreshWindow();
            Notification::make()->title('Submitted for admin approval')->success()->send();
        } catch (ValidationException $exception) {
            Notification::make()
                ->title('Could not submit')
                ->body(collect($exception->errors())->flatten()->first())
                ->danger()
                ->send();
        }
    }

    public function approve(ExamWindowService $service): void
    {
        abort_unless($this->window, 404);

        try {
            $service->approve($this->window, Auth::user());
            $this->refreshWindow();
            Notification::make()->title('Exam approved — you can publish results')->success()->send();
        } catch (ValidationException $exception) {
            Notification::make()
                ->title('Could not approve')
                ->body(collect($exception->errors())->flatten()->first())
                ->danger()
                ->send();
        }
    }

    public function reopenForTeachers(ExamWindowService $service): void
    {
        abort_unless($this->window, 404);

        try {
            $service->reopen($this->window, Auth::user());
            $this->refreshWindow();
            Notification::make()->title('Returned to teachers for corrections')->success()->send();
        } catch (ValidationException $exception) {
            Notification::make()
                ->title('Could not reopen')
                ->body(collect($exception->errors())->flatten()->first())
                ->danger()
                ->send();
        }
    }

    public function content(Schema $schema): Schema
    {
        $service = app(ExamWindowService::class);
        $user = Auth::user();

        return $schema->components([
            View::make('filament.pages.partials.exam-window-detail')
                ->viewData(fn (): array => [
                    'window' => $this->window,
                    'progress' => $this->window ? $service->progress($this->window) : null,
                    'batchLabel' => $this->window?->batch
                        ? ClassSectionLabel::forBatch($this->window->batch, includeSession: true, includeShift: false)
                        : '—',
                    'marksEntryUrl' => fn (?int $sessionId): string => $sessionId
                        ? ActivityAttendancePage::getUrl(['id' => $sessionId])
                        : '#',
                    'reviewUrl' => $this->window
                        ? TestMarksReviewPage::getUrl(['group' => $this->window->test_key])
                        : '#',
                    'canOpen' => $this->window?->status === ExamWindowStatus::Draft
                        && $service->canUserApprove($user ?? new \App\Models\User),
                    'canSubmit' => $this->window && $user
                        ? $service->canUserSubmit($user, $this->window)
                        : false,
                    'canApprove' => $this->window?->status === ExamWindowStatus::Submitted
                        && $user
                        && $service->canUserApprove($user),
                    'canReopen' => $this->window && $user
                        ? $service->canUserReopen($user, $this->window)
                        : false,
                    'canEnterMarks' => fn (\App\Models\ExamWindowSubject $row): bool => $this->window && $user
                        ? $service->canUserEnterSubject($user, $this->window, $row)
                        : false,
                    'canPublish' => $this->window?->status === ExamWindowStatus::Approved
                        && CrmAccess::can($user, CrmPermission::MarksImport),
                ]),
        ]);
    }

    protected function refreshWindow(): void
    {
        if (! $this->windowId) {
            return;
        }

        $this->window = ExamWindow::query()
            ->with([
                'batch.course',
                'batch.academicSession',
                'activityType',
                'subjects.courseSubject',
                'subjects.enteredBy',
                'subjects.activitySession',
                'submittedBy',
                'approvedBy',
            ])
            ->findOrFail($this->windowId);

        $this->abortUnlessAssignedSubject();
    }

    protected function abortUnlessAssignedSubject(): void
    {
        if (! $this->window) {
            return;
        }

        $subjectScope = app(ExamWindowService::class)->assignedSubjectScope(Auth::user());

        if ($subjectScope === null) {
            return;
        }

        $batchAllowed = in_array((int) $this->window->batch_id, $subjectScope['batch_ids'], true);
        $subjectAllowed = $this->window->subjects->contains(
            fn ($row): bool => in_array((int) $row->course_subject_id, $subjectScope['subject_ids'], true),
        );

        abort_unless($batchAllowed && $subjectAllowed, 403);
    }
}
