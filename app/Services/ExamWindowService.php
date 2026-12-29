<?php

namespace App\Services;

use App\Enums\BatchStaffRole;
use App\Enums\CrmPermission;
use App\Enums\ExamWindowStatus;
use App\Enums\RoleName;
use App\Enums\StaffJobRole;
use App\Models\ActivitySession;
use App\Models\ActivityType;
use App\Models\Batch;
use App\Models\BatchStaffAssignment;
use App\Models\CourseSubject;
use App\Models\ExamWindow;
use App\Models\ExamWindowSubject;
use App\Models\User;
use App\Support\CrmAccess;
use App\Support\PublishedResultsGate;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ExamWindowService
{
    public function __construct(
        protected ActivityMarksBulkImportService $marksImport,
        protected AuditService $audit,
    ) {}

    /**
     * @param  array{batch_id: int, activity_type_id: int, test_name: string, session_date: string, open_immediately?: bool, remarks?: ?string}  $data
     */
    public function create(array $data, User $admin): ExamWindow
    {
        $batch = Batch::query()->with(['course', 'subjects'])->findOrFail((int) $data['batch_id']);
        $activityType = ActivityType::query()->findOrFail((int) $data['activity_type_id']);

        if (! $activityType->supportsScoring()) {
            throw ValidationException::withMessages([
                'activity_type_id' => 'Select an exam type that supports marks.',
            ]);
        }

        $subjects = $batch->subjects->filter(fn (CourseSubject $s): bool => $s->is_active);

        if ($subjects->isEmpty()) {
            throw ValidationException::withMessages([
                'batch_id' => 'Select subjects on this section first — then create the exam.',
            ]);
        }

        $testName = trim((string) $data['test_name']);
        $sessionDate = (string) $data['session_date'];
        $testKey = $this->marksImport->buildTestKey($testName, $sessionDate, $batch->id);

        if (ExamWindow::query()->where('batch_id', $batch->id)->where('test_key', $testKey)->exists()) {
            throw ValidationException::withMessages([
                'test_name' => 'An exam with this name and date already exists for this section.',
            ]);
        }

        $openImmediately = (bool) ($data['open_immediately'] ?? true);

        return DB::transaction(function () use ($batch, $activityType, $testName, $sessionDate, $testKey, $subjects, $admin, $openImmediately, $data): ExamWindow {
            $window = ExamWindow::query()->create([
                'batch_id' => $batch->id,
                'activity_type_id' => $activityType->id,
                'test_name' => $testName,
                'session_date' => $sessionDate,
                'test_key' => $testKey,
                'status' => $openImmediately ? ExamWindowStatus::Open : ExamWindowStatus::Draft,
                'created_by_user_id' => $admin->id,
                'remarks' => filled($data['remarks'] ?? null) ? trim((string) $data['remarks']) : null,
            ]);

            $configsBySubject = collect(is_array($data['subject_configs'] ?? null) ? $data['subject_configs'] : [])
                ->keyBy(fn (array $row): int => (int) ($row['course_subject_id'] ?? 0));

            foreach ($subjects as $subject) {
                $cfg = $configsBySubject->get($subject->id, []);
                $hasPractical = ! empty($cfg['has_practical']);

                if ($hasPractical) {
                    $theoryMax = max(1, (int) ($cfg['theory_max_marks'] ?? 70));
                    $practicalMax = max(1, (int) ($cfg['practical_max_marks'] ?? 30));
                    $maxMarks = $theoryMax + $practicalMax;
                } else {
                    $theoryMax = null;
                    $practicalMax = null;
                    $maxMarks = max(1, (int) ($cfg['max_marks'] ?? $subject->default_max_marks ?? 100));
                }

                $windowSubject = ExamWindowSubject::query()->create([
                    'exam_window_id' => $window->id,
                    'course_subject_id' => $subject->id,
                    'max_marks' => $maxMarks,
                    'has_practical' => $hasPractical,
                    'theory_max_marks' => $theoryMax,
                    'practical_max_marks' => $practicalMax,
                ]);

                $session = $this->provisionSession($window, $windowSubject, $subject, $activityType, $admin);
                $windowSubject->update(['activity_session_id' => $session->id]);
            }

            $this->audit->log(
                'exam_window_created',
                $window,
                null,
                [
                    'test_key' => $testKey,
                    'subject_count' => $subjects->count(),
                    'status' => $window->status->value,
                ],
                user: $admin,
            );

            return $window->fresh([
                'batch.course',
                'batch.academicSession',
                'activityType',
                'subjects.courseSubject',
                'subjects.activitySession',
            ]);
        });
    }

    public function open(ExamWindow $window, User $admin): ExamWindow
    {
        $this->assertAdmin($admin);

        if ($window->status !== ExamWindowStatus::Draft) {
            throw ValidationException::withMessages([
                'status' => 'Only draft exams can be opened for teachers.',
            ]);
        }

        $window->update(['status' => ExamWindowStatus::Open]);

        $this->audit->log('exam_window_opened', $window, null, [], user: $admin);

        return $window->fresh();
    }

    public function submit(ExamWindow $window, User $user): ExamWindow
    {
        if (! $this->canUserSubmit($user, $window)) {
            throw ValidationException::withMessages([
                'status' => 'You are not allowed to submit this exam for approval.',
            ]);
        }

        if ($window->status !== ExamWindowStatus::Open) {
            throw ValidationException::withMessages([
                'status' => 'Only open exams can be submitted for approval.',
            ]);
        }

        $hasAnyMarks = $window->subjects()->whereNotNull('marks_entered_at')->exists();

        if (! $hasAnyMarks) {
            throw ValidationException::withMessages([
                'status' => 'Enter marks for at least one subject before submitting for approval.',
            ]);
        }

        $window->update([
            'status' => ExamWindowStatus::Submitted,
            'submitted_by_user_id' => $user->id,
            'submitted_at' => now(),
        ]);

        $this->audit->log('exam_window_submitted', $window, null, [], user: $user);

        return $window->fresh();
    }

    public function approve(ExamWindow $window, User $admin): ExamWindow
    {
        $this->assertAdmin($admin);

        if ($window->status !== ExamWindowStatus::Submitted) {
            throw ValidationException::withMessages([
                'status' => 'Only submitted exams can be approved.',
            ]);
        }

        $window->update([
            'status' => ExamWindowStatus::Approved,
            'approved_by_user_id' => $admin->id,
            'approved_at' => now(),
        ]);

        $this->audit->log('exam_window_approved', $window, null, [], user: $admin);

        return $window->fresh();
    }

    public function reopen(ExamWindow $window, User $admin): ExamWindow
    {
        $this->assertAdmin($admin);

        if (! in_array($window->status, [ExamWindowStatus::Submitted, ExamWindowStatus::Approved], true)) {
            throw ValidationException::withMessages([
                'status' => 'Only submitted or approved exams can be returned to teachers.',
            ]);
        }

        if (filled($window->test_key) && PublishedResultsGate::isPublishedGroupKey((string) $window->test_key)) {
            throw ValidationException::withMessages([
                'status' => 'Unpublish results before returning this exam to teachers.',
            ]);
        }

        $window->update([
            'status' => ExamWindowStatus::Open,
            'submitted_by_user_id' => null,
            'submitted_at' => null,
            'approved_by_user_id' => null,
            'approved_at' => null,
        ]);

        $this->audit->log('exam_window_reopened', $window, null, [], user: $admin);

        return $window->fresh();
    }

    public function canUserReopen(User $user, ExamWindow $window): bool
    {
        if (! $this->isAdmin($user)) {
            return false;
        }

        if (! in_array($window->status, [ExamWindowStatus::Submitted, ExamWindowStatus::Approved], true)) {
            return false;
        }

        return ! (filled($window->test_key) && PublishedResultsGate::isPublishedGroupKey((string) $window->test_key));
    }

    public function assertSessionEditableByUser(ActivitySession $session, User $user): void
    {
        if ($this->isAdmin($user)) {
            return;
        }

        $windowId = (int) ($session->metadataValue('exam_window_id') ?? 0);

        $window = $windowId > 0
            ? ExamWindow::query()->find($windowId)
            : ExamWindowSubject::query()
                ->where('activity_session_id', $session->id)
                ->with('examWindow')
                ->first()
                ?->examWindow;

        if (! $window) {
            return;
        }

        if (! $window->status->allowsTeacherEntry()) {
            throw ValidationException::withMessages([
                'status' => 'This exam is not open for teacher marks entry.',
            ]);
        }
    }

    public function findForGroupKey(string $groupKey, ?int $batchId = null): ?ExamWindow
    {
        return ExamWindow::query()
            ->where('test_key', $groupKey)
            ->when($batchId !== null, fn ($q) => $q->where('batch_id', $batchId))
            ->with(['batch', 'subjects.courseSubject'])
            ->first();
    }

    public function assertApprovedForPublish(string $groupKey, ?int $batchId = null): void
    {
        $window = $this->findForGroupKey($groupKey, $batchId);

        if (! $window) {
            return;
        }

        if ($window->status !== ExamWindowStatus::Approved) {
            throw ValidationException::withMessages([
                'status' => 'Approve this exam before publishing results. Open it from Exams.',
            ]);
        }
    }

    public function recordMarksEntry(ActivitySession $session, User $staff): void
    {
        $subjectId = (int) ($session->metadataValue('course_subject_id') ?? 0);

        if ($subjectId <= 0) {
            return;
        }

        $windowSubject = ExamWindowSubject::query()
            ->where('activity_session_id', $session->id)
            ->orWhere(function ($query) use ($subjectId, $session): void {
                $query->where('course_subject_id', $subjectId)
                    ->whereHas('examWindow', fn ($w) => $w
                        ->where('batch_id', $session->batch_id)
                        ->where('test_key', $session->metadataValue('test_key')));
            })
            ->first();

        if (! $windowSubject) {
            return;
        }

        $windowSubject->update([
            'activity_session_id' => $session->id,
            'entered_by_user_id' => $staff->id,
            'marks_entered_at' => now(),
        ]);
    }

    /**
     * @return array{
     *     total: int,
     *     entered: int,
     *     pending: int,
     *     subjects: list<array{id: int, name: string, max_marks: int, entered: bool, entered_by: ?string}>
     * }
     */
    public function progress(ExamWindow $window): array
    {
        $window->loadMissing(['subjects.courseSubject', 'subjects.enteredBy']);

        $subjects = $window->subjects->map(fn (ExamWindowSubject $row): array => [
            'id' => $row->id,
            'name' => $row->courseSubject?->name ?? 'Subject',
            'max_marks' => $row->max_marks,
            'has_practical' => (bool) $row->has_practical,
            'theory_max_marks' => $row->theory_max_marks,
            'practical_max_marks' => $row->practical_max_marks,
            'entered' => $row->hasMarksEntered(),
            'entered_by' => $row->enteredBy?->name,
            'activity_session_id' => $row->activity_session_id,
        ])->values()->all();

        $entered = collect($subjects)->where('entered', true)->count();

        return [
            'total' => count($subjects),
            'entered' => $entered,
            'pending' => count($subjects) - $entered,
            'subjects' => $subjects,
        ];
    }

    /**
     * @return list<array{
     *     window: ExamWindow,
     *     subject: ExamWindowSubject,
     *     role: BatchStaffRole,
     * }>
     */
    public function pendingEntriesForUser(User $user): array
    {
        $assignments = BatchStaffAssignment::query()
            ->where('user_id', $user->id)
            ->with(['batch', 'courseSubject'])
            ->get();

        if ($assignments->isEmpty()) {
            return [];
        }

        $batchIds = $assignments->pluck('batch_id')->unique()->all();

        $windows = ExamWindow::query()
            ->whereIn('batch_id', $batchIds)
            ->where('status', ExamWindowStatus::Open)
            ->with(['batch.course', 'batch.academicSession', 'subjects.courseSubject', 'activityType'])
            ->orderByDesc('session_date')
            ->get();

        $rows = [];

        foreach ($windows as $window) {
            foreach ($window->subjects as $windowSubject) {
                if ($windowSubject->hasMarksEntered()) {
                    continue;
                }

                if ($this->canUserEnterSubject($user, $window, $windowSubject)) {
                    $rows[] = [
                        'window' => $window,
                        'subject' => $windowSubject,
                        'role' => $this->roleForSubject($user, $window, $windowSubject),
                    ];
                }
            }
        }

        return $rows;
    }

    /**
     * @return list<array{window: ExamWindow, can_submit: bool}>
     */
    public function submitCandidatesForUser(User $user): array
    {
        $leadBatchIds = BatchStaffAssignment::query()
            ->where('user_id', $user->id)
            ->where('role', BatchStaffRole::LeadTeacher)
            ->pluck('batch_id')
            ->all();

        if ($leadBatchIds === [] && ! $this->isAdmin($user)) {
            return [];
        }

        $query = ExamWindow::query()
            ->where('status', ExamWindowStatus::Open)
            ->with(['batch.course', 'batch.academicSession', 'activityType'])
            ->orderByDesc('session_date');

        if (! $this->isAdmin($user)) {
            $query->whereIn('batch_id', $leadBatchIds);
        }

        return $query->get()
            ->map(fn (ExamWindow $window): array => [
                'window' => $window,
                'can_submit' => $this->canUserSubmit($user, $window),
            ])
            ->all();
    }

    public function canUserEnterSubject(User $user, ExamWindow $window, ExamWindowSubject $windowSubject): bool
    {
        if (filled($window->test_key) && PublishedResultsGate::marksAreLocked((string) $window->test_key)) {
            return false;
        }

        if (CrmAccess::can($user, CrmPermission::AcademicsManage)) {
            return true;
        }

        if (! $window->status->allowsTeacherEntry()) {
            return false;
        }

        return BatchStaffAssignment::query()
            ->where('batch_id', $window->batch_id)
            ->where('user_id', $user->id)
            ->where('role', BatchStaffRole::SubjectTeacher)
            ->where('course_subject_id', $windowSubject->course_subject_id)
            ->exists();
    }

    /**
     * null means this login sees every exam. A teacher gets only assigned class + subject.
     *
     * @return array{batch_ids: list<int>, subject_ids: list<int>, subject_names: list<string>}|null
     */
    public function assignedSubjectScope(?User $user): ?array
    {
        if (! $user?->is_active) {
            return [
                'batch_ids' => [],
                'subject_ids' => [],
                'subject_names' => [],
            ];
        }

        if ($user->hasRole(RoleName::SuperAdmin->value) || CrmAccess::can($user, CrmPermission::AcademicsManage)) {
            return null;
        }

        if (! $user->hasRole(StaffJobRole::Teacher->value)) {
            return null;
        }

        $assignments = BatchStaffAssignment::query()
            ->where('user_id', $user->id)
            ->where('role', BatchStaffRole::SubjectTeacher)
            ->whereNotNull('course_subject_id')
            ->with('courseSubject')
            ->get();

        $names = [];

        foreach ($assignments as $assignment) {
            $name = trim((string) ($assignment->courseSubject?->name ?? ''));

            if ($name !== '') {
                $names[] = $name;
            }
        }

        return [
            'batch_ids' => $assignments->pluck('batch_id')->map(fn (mixed $id): int => (int) $id)->unique()->values()->all(),
            'subject_ids' => $assignments->pluck('course_subject_id')->map(fn (mixed $id): int => (int) $id)->unique()->values()->all(),
            'subject_names' => array_values(array_unique($names)),
        ];
    }

    public function canUserSubmit(User $user, ExamWindow $window): bool
    {
        if ($window->status !== ExamWindowStatus::Open) {
            return false;
        }

        if ($this->isAdmin($user)) {
            return true;
        }

        return BatchStaffAssignment::query()
            ->where('batch_id', $window->batch_id)
            ->where('user_id', $user->id)
            ->where('role', BatchStaffRole::LeadTeacher)
            ->exists();
    }

    public function canUserApprove(User $user): bool
    {
        return $this->isAdmin($user);
    }

    protected function roleForSubject(User $user, ExamWindow $window, ExamWindowSubject $windowSubject): BatchStaffRole
    {
        $isSubjectTeacher = BatchStaffAssignment::query()
            ->where('batch_id', $window->batch_id)
            ->where('user_id', $user->id)
            ->where('role', BatchStaffRole::SubjectTeacher)
            ->where('course_subject_id', $windowSubject->course_subject_id)
            ->exists();

        return $isSubjectTeacher ? BatchStaffRole::SubjectTeacher : BatchStaffRole::LeadTeacher;
    }

    protected function isAdmin(User $user): bool
    {
        return CrmAccess::can($user, CrmPermission::AcademicsManage);
    }

    protected function assertAdmin(User $user): void
    {
        if (! $this->isAdmin($user)) {
            throw ValidationException::withMessages([
                'permission' => 'You do not have permission to manage this exam.',
            ]);
        }
    }

    protected function provisionSession(
        ExamWindow $window,
        ExamWindowSubject $windowSubject,
        CourseSubject $subject,
        ActivityType $activityType,
        User $admin,
    ): ActivitySession {
        $existing = ActivitySession::query()
            ->where('activity_type_id', $activityType->id)
            ->where('batch_id', $window->batch_id)
            ->whereDate('session_date', $window->session_date)
            ->where('metadata->test_key', $window->test_key)
            ->where('metadata->subject', $subject->name)
            ->first();

        if ($existing) {
            $existing->update([
                'metadata' => array_merge($existing->metadata ?? [], [
                    'max_marks' => $windowSubject->max_marks,
                    'has_practical' => (bool) $windowSubject->has_practical,
                    'theory_max_marks' => $windowSubject->theory_max_marks,
                    'practical_max_marks' => $windowSubject->practical_max_marks,
                    'course_subject_id' => $subject->id,
                    'exam_window_id' => $window->id,
                ]),
            ]);

            return $existing;
        }

        return ActivitySession::query()->create([
            'activity_type_id' => $activityType->id,
            'title' => "{$window->test_name} — {$subject->name}",
            'session_date' => $window->session_date,
            'batch_id' => $window->batch_id,
            'metadata' => [
                'test_key' => $window->test_key,
                'test_name' => $window->test_name,
                'subject' => $subject->name,
                'max_marks' => $windowSubject->max_marks,
                'has_practical' => (bool) $windowSubject->has_practical,
                'theory_max_marks' => $windowSubject->theory_max_marks,
                'practical_max_marks' => $windowSubject->practical_max_marks,
                'course_subject_id' => $subject->id,
                'exam_window_id' => $window->id,
            ],
            'created_by_user_id' => $admin->id,
        ]);
    }
}
