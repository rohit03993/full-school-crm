<?php

namespace App\Services;

use App\Enums\BatchStaffRole;
use App\Enums\BatchStatus;
use App\Enums\CrmPermission;
use App\Enums\RoleName;
use App\Enums\StaffJobRole;
use App\Enums\StudentCaseStatus;
use App\Enums\StudentStatus;
use App\Enums\VisitMeetingAssignmentStatus;
use App\Models\Batch;
use App\Models\BatchStaffAssignment;
use App\Models\CourseSubject;
use App\Models\Student;
use App\Models\User;
use App\Support\CrmAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

class BatchStaffAssignmentService
{
    /**
     * @param  array<int, array{course_subject_id?: mixed, user_id?: mixed}>  $subjectRows
     */
    public function sync(Batch $batch, ?int $leadTeacherUserId, array $subjectRows): void
    {
        $batch->loadMissing('course');

        if ($leadTeacherUserId) {
            $this->assertActiveStaff($leadTeacherUserId, 'lead_teacher_user_id');
        }

        $normalizedSubjects = $this->normalizeSubjectRows($batch, $subjectRows);

        BatchStaffAssignment::query()->where('batch_id', $batch->id)->delete();

        if ($leadTeacherUserId) {
            BatchStaffAssignment::query()->create([
                'batch_id' => $batch->id,
                'user_id' => $leadTeacherUserId,
                'role' => BatchStaffRole::LeadTeacher,
                'course_subject_id' => null,
            ]);
        }

        foreach ($normalizedSubjects as $row) {
            BatchStaffAssignment::query()->create([
                'batch_id' => $batch->id,
                'user_id' => $row['user_id'],
                'role' => BatchStaffRole::SubjectTeacher,
                'course_subject_id' => $row['course_subject_id'],
            ]);
        }
    }

    /**
     * @return array{
     *     lead_teacher_user_id: ?int,
     *     subject_teacher_assignments: array<int, array{course_subject_id: int, subject_name: string, user_id: ?int}>
     * }
     */
    public function formStateForBatch(Batch $batch): array
    {
        $batch->loadMissing([
            'activeSubjects',
            'staffAssignments.user',
            'staffAssignments.courseSubject',
        ]);

        $lead = $batch->staffAssignments->first(fn (BatchStaffAssignment $row): bool => $row->isLeadTeacher());

        $assignedBySubject = $batch->staffAssignments
            ->filter(fn (BatchStaffAssignment $row): bool => $row->isSubjectTeacher() && filled($row->course_subject_id))
            ->groupBy(fn (BatchStaffAssignment $row): int => (int) $row->course_subject_id);

        $subjectRows = $batch->activeSubjects
            ->map(function (CourseSubject $subject) use ($assignedBySubject): array {
                $userIds = $assignedBySubject
                    ->get($subject->id, collect())
                    ->pluck('user_id')
                    ->map(fn (mixed $id): int => (int) $id)
                    ->unique()
                    ->values()
                    ->all();

                return [
                    'course_subject_id' => $subject->id,
                    'subject_name' => $subject->displayLabel(),
                    'user_id' => $userIds[0] ?? null,
                    'user_ids' => $userIds,
                ];
            })
            ->values()
            ->all();

        return [
            'lead_teacher_user_id' => $lead?->user_id,
            'subject_teacher_assignments' => $subjectRows,
        ];
    }

    /**
     * @return array<int, array{
     *     batch: Batch,
     *     role: BatchStaffRole,
     *     course_subject: ?CourseSubject,
     * }>
     */
    public function assignmentsForUser(User $user): array
    {
        $rows = BatchStaffAssignment::query()
            ->where('user_id', $user->id)
            ->with([
                'batch.course',
                'batch.academicSession',
                'courseSubject',
            ])
            ->get()
            ->sortBy(fn (BatchStaffAssignment $row): string => $row->batch?->name ?? '')
            ->values();

        return $rows->map(fn (BatchStaffAssignment $row): array => [
            'batch' => $row->batch,
            'role' => $row->role,
            'course_subject' => $row->courseSubject,
        ])->all();
    }

    public function userHasTeachingAssignments(User $user): bool
    {
        return BatchStaffAssignment::query()
            ->where('user_id', $user->id)
            ->exists();
    }

    /**
     * Teacher / Faculty only sees classes assigned in Class & Sections.
     * Super Admin and Academic coordinator keep the full list.
     */
    public function shouldLimitToAssignedClasses(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        if ($user->hasRole(RoleName::SuperAdmin->value)) {
            return false;
        }

        if (CrmAccess::can($user, CrmPermission::AcademicsManage)
            || CrmAccess::can($user, CrmPermission::HomeworkManage)) {
            return false;
        }

        return $user->hasRole(StaffJobRole::Teacher->value);
    }

    /**
     * @return list<int>|null null means no class lock
     */
    public function limitedBatchIdsFor(?User $user): ?array
    {
        if (! $this->shouldLimitToAssignedClasses($user) || ! $user) {
            return null;
        }

        return $this->assignedBatchIds($user);
    }

    /**
     * @return list<int>
     */
    public function assignedBatchIds(User $user): array
    {
        return BatchStaffAssignment::query()
            ->where('user_id', $user->id)
            ->pluck('batch_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->filter(fn (int $id): bool => $id > 0)
            ->unique()
            ->values()
            ->all();
    }

    public function canAccessClass(?User $user, int $batchId): bool
    {
        if ($batchId < 1) {
            return false;
        }

        $ids = $this->limitedBatchIdsFor($user);

        if ($ids === null) {
            return true;
        }

        return in_array($batchId, $ids, true);
    }

    public function canViewStudent(?User $user, Student|int $student): bool
    {
        $studentId = $student instanceof Student ? (int) $student->id : (int) $student;

        if ($studentId < 1) {
            return false;
        }

        $query = Student::query()->whereKey($studentId);
        $this->constrainStudentsQuery($query, $user);

        return $query->exists();
    }

    /**
     * @return array<int, string>
     */
    public function activeBatchOptionsFor(?User $user): array
    {
        $query = Batch::query()
            ->where('status', BatchStatus::Active)
            ->with('course')
            ->orderBy('name');

        $ids = $this->limitedBatchIdsFor($user);

        if ($ids !== null) {
            if ($ids === []) {
                return [];
            }

            $query->whereIn('id', $ids);
        }

        return $query
            ->get()
            ->mapWithKeys(fn (Batch $batch): array => [
                $batch->id => filled($batch->course?->name)
                    ? "{$batch->name} · {$batch->course->name}"
                    : (string) $batch->name,
            ])
            ->all();
    }

    public function constrainStudentsQuery(Builder $query, ?User $user): Builder
    {
        if (CrmAccess::isLeadsOnlyCounsellor($user) && $user instanceof User) {
            return $query->where(function (Builder $allowed) use ($user): void {
                // 1. Open non-enrolled leads assigned to this counsellor (or created/visited by them)
                $allowed->where(function (Builder $lead) use ($user): void {
                    $lead->where('status', '!=', StudentStatus::Enrolled->value)
                        ->whereDoesntHave('activeEnrollment')
                        ->where(function (Builder $owned) use ($user): void {
                            $owned->whereHas('enquiries', function (Builder $e) use ($user): void {
                                $e->where('meeting_with_user_id', $user->id)
                                    ->whereNotNull('calling_assigned_at');
                            })->orWhereHas('visits', fn (Builder $v) => $v->where('staff_user_id', $user->id));
                        });
                })
                // 2. Any open campus meeting explicitly assigned to this counsellor
                ->orWhereExists(function ($meeting) use ($user): void {
                    $meeting->selectRaw('1')
                        ->from('visit_meeting_assignments')
                        ->whereColumn('visit_meeting_assignments.student_id', 'students.id')
                        ->where('visit_meeting_assignments.assigned_to_user_id', $user->id)
                        ->where('visit_meeting_assignments.status', VisitMeetingAssignmentStatus::Open->value);
                })
                // 3. Any open support case explicitly assigned to this counsellor
                ->orWhereExists(function ($case) use ($user): void {
                    $case->selectRaw('1')
                        ->from('student_cases')
                        ->whereColumn('student_cases.student_id', 'students.id')
                        ->where('student_cases.current_assignee_user_id', $user->id)
                        ->where('student_cases.status', StudentCaseStatus::Open->value);
                });
            });
        }

        $ids = $this->limitedBatchIdsFor($user);

        if ($ids === null) {
            return $query;
        }

        if ($ids === []) {
            return $query->whereRaw('0 = 1');
        }

        return $query->whereHas(
            'batchStudents',
            fn (Builder $batchStudents): Builder => $batchStudents
                ->where('is_active', true)
                ->whereIn('batch_id', $ids),
        );
    }

    public function constrainBatchColumn(Builder $query, ?User $user, string $column = 'batch_id'): Builder
    {
        $ids = $this->limitedBatchIdsFor($user);

        if ($ids === null) {
            return $query;
        }

        if ($ids === []) {
            return $query->whereRaw('0 = 1');
        }

        return $query->whereIn($column, $ids);
    }

    /**
     * @param  array<int, array{course_subject_id?: mixed, user_id?: mixed}>  $rows
     * @return array<int, array{user_id: int, course_subject_id: int}>
     */
    protected function normalizeSubjectRows(Batch $batch, array $rows): array
    {
        if (! $batch->course_id) {
            return [];
        }

        $validSubjectIds = $batch->activeSubjects()
            ->pluck('course_subjects.id')
            ->all();

        $normalized = [];
        $seenPairs = [];

        foreach ($rows as $row) {
            $subjectId = (int) ($row['course_subject_id'] ?? 0);
            $userId = filled($row['user_id'] ?? null) ? (int) $row['user_id'] : null;

            if ($subjectId <= 0 || $userId === null) {
                continue;
            }

            if (! in_array($subjectId, $validSubjectIds, true)) {
                throw ValidationException::withMessages([
                    'subject_teacher_assignments' => 'One or more subjects are not selected for this section.',
                ]);
            }

            $pair = $subjectId.'-'.$userId;

            if (isset($seenPairs[$pair])) {
                continue;
            }

            $seenPairs[$pair] = true;
            $this->assertActiveStaff($userId, 'subject_teacher_assignments');

            $normalized[] = [
                'user_id' => $userId,
                'course_subject_id' => $subjectId,
            ];
        }

        return $normalized;
    }

    protected function assertActiveStaff(int $userId, string $field): void
    {
        $exists = User::query()
            ->whereKey($userId)
            ->where('is_active', true)
            ->exists();

        if (! $exists) {
            throw ValidationException::withMessages([
                $field => 'Selected staff member is inactive or not found.',
            ]);
        }
    }
}
