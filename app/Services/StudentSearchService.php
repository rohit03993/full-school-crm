<?php

namespace App\Services;

use App\Enums\StudentStatus;
use App\Models\Enquiry;
use App\Models\Student;
use App\Models\User;
use App\Support\CrmPagination;
use Illuminate\Database\Eloquent\Collection;

class StudentSearchService
{
    public const OUTCOME_FOUND = 'found';

    public const OUTCOME_MULTIPLE = 'multiple';

    public const OUTCOME_NOT_FOUND = 'not_found';

    public function __construct(
        protected BatchStaffAssignmentService $classAssignments,
    ) {}

    /**
     * @return array<int|string, mixed>
     */
    protected function searchRelations(): array
    {
        return [
            'latestEnquiry.course',
            'lastCall.staff',
            'activeEnrollment.admission.documents',
            'activeBatchStudent.batch',
            'latestDrop.batch',
            'admissions' => fn ($query) => $query->latest()->limit(1)->with('documents'),
        ];
    }

    /**
     * @return array{outcome: string, student: ?Student, students: Collection<int, Student>}
     */
    public function search(
        ?string $mobile,
        ?string $name,
        ?string $enrollment = null,
        ?string $enquiryNumber = null,
        ?User $viewer = null,
    ): array {
        $mobile = $this->digitsOnly($mobile);
        $name = filled($name) ? trim($name) : null;
        $enrollment = filled($enrollment) ? trim($enrollment) : null;
        $enquiryNumber = filled($enquiryNumber) ? strtoupper(trim($enquiryNumber)) : null;

        if (filled($mobile)) {
            $student = Student::query()
                ->with($this->searchRelations())
                ->where(function ($query) use ($mobile): void {
                    $query->where('mobile', $mobile)
                        ->orWhere('alternate_mobile', $mobile);
                });
            $this->classAssignments->constrainStudentsQuery($student, $viewer);
            $student = $student->first();

            return $this->result(
                $student ? self::OUTCOME_FOUND : self::OUTCOME_NOT_FOUND,
                $student,
            );
        }

        if (filled($enquiryNumber)) {
            $enquiry = Enquiry::query()
                ->with(['student' => fn ($query) => $query->with($this->searchRelations()), 'course'])
                ->where('enquiry_number', $enquiryNumber)
                ->first();

            if ($enquiry?->student && $this->classAssignments->canViewStudent($viewer, $enquiry->student)) {
                return $this->result(self::OUTCOME_FOUND, $enquiry->student);
            }

            return $this->result(self::OUTCOME_NOT_FOUND);
        }

        if (filled($enrollment)) {
            $enrollmentRecord = \App\Models\Enrollment::query()
                ->with(['student' => fn ($query) => $query->with($this->searchRelations())])
                ->where('enrollment_number', strtoupper($enrollment))
                ->first();

            if ($enrollmentRecord?->student && $this->classAssignments->canViewStudent($viewer, $enrollmentRecord->student)) {
                return $this->result(self::OUTCOME_FOUND, $enrollmentRecord->student);
            }

            return $this->result(self::OUTCOME_NOT_FOUND);
        }

        if (filled($name)) {
            $students = Student::query()
                ->with($this->searchRelations())
                ->whereRaw('LOWER(name) LIKE ?', ['%'.mb_strtolower($name).'%']);
            $this->classAssignments->constrainStudentsQuery($students, $viewer);
            $students = $students
                ->orderBy('name')
                ->orderByDesc('updated_at')
                ->limit(CrmPagination::PER_PAGE)
                ->get();

            if ($students->isEmpty()) {
                return $this->result(self::OUTCOME_NOT_FOUND);
            }

            if ($students->count() === 1) {
                return $this->result(self::OUTCOME_FOUND, $students->first());
            }

            return $this->result(self::OUTCOME_MULTIPLE, students: $students);
        }

        return $this->result(self::OUTCOME_NOT_FOUND);
    }

    /**
     * @param  Collection<int, Student>|null  $students
     * @return array{outcome: string, student: ?Student, students: Collection<int, Student>}
     */
    protected function result(string $outcome, ?Student $student = null, ?Collection $students = null): array
    {
        return [
            'outcome' => $outcome,
            'student' => $student,
            'students' => $students ?? new Collection,
        ];
    }

    /**
     * Detect whether a 10-digit mobile already belongs to a student/lead outside the viewer's
     * visibility scope (e.g., an enrolled student or another caller's lead for a Counsellor-only user),
     * so Find Student never mistakenly opens "Create New Walk-In Enquiry" and overwrites/hijacks it.
     *
     * @return array{type: 'enrolled'|'other_lead', assigned_to: ?string}|null
     */
    public function describeHiddenMobileMatch(?string $mobile, ?User $viewer = null): ?array
    {
        $mobile = $this->digitsOnly($mobile);

        if (! filled($mobile)) {
            return null;
        }

        $matches = Student::query()
            ->with(['activeEnrollment', 'enquiries' => fn ($q) => $q->latest()->limit(1)->with('meetingWith')])
            ->where(function ($query) use ($mobile): void {
                $query->where('mobile', $mobile)
                    ->orWhere('alternate_mobile', $mobile);
            })
            ->get();

        if ($matches->isEmpty()) {
            return null;
        }

        $hasVisible = $matches->contains(
            fn (Student $student): bool => $this->classAssignments->canViewStudent($viewer, $student),
        );

        if ($hasVisible) {
            return null;
        }

        $enrolled = $matches->first(
            fn (Student $student): bool => $student->status === StudentStatus::Enrolled || $student->activeEnrollment !== null,
        );

        if ($enrolled !== null) {
            return [
                'type' => 'enrolled',
                'assigned_to' => null,
            ];
        }

        $existingLead = $matches->first();
        $latestEnquiry = $existingLead?->enquiries->first();
        $assignedTo = $latestEnquiry?->calling_assigned_at && $latestEnquiry->meetingWith
            ? (string) $latestEnquiry->meetingWith->name
            : null;

        return [
            'type' => 'other_lead',
            'assigned_to' => $assignedTo,
        ];
    }

    protected function digitsOnly(?string $value): ?string
    {
        if (blank($value)) {
            return null;
        }

        $digits = preg_replace('/\D/', '', $value);

        return filled($digits) ? $digits : null;
    }

    /**
     * Top-bar lookup: name, mobile, or roll. Returns leads and students together.
     *
     * @return Collection<int, Student>
     */
    public function quickSearch(string $term, int $limit = 8, ?User $viewer = null): Collection
    {
        $term = trim(preg_replace('/\s+/u', ' ', $term) ?? '');

        if ($term === '') {
            return new Collection;
        }

        $like = '%'.$this->escapeLike(mb_strtolower($term)).'%';
        $digits = $this->digitsOnly($term);
        $roll = $this->escapeLike(strtoupper($term));
        $words = array_values(array_filter(
            preg_split('/\s+/u', $term) ?: [],
            fn (string $word): bool => mb_strlen($word) >= 2,
        ));

        $query = Student::query()
            ->with([
                'activeEnrollment',
                'latestEnquiry',
                'activeBatchStudent.batch.course',
                'activeBatchStudent.batch.academicSession',
            ])
            ->where(function ($query) use ($like, $digits, $roll, $words): void {
                $query->whereRaw('LOWER(name) LIKE ?', [$like]);

                foreach ($words as $word) {
                    $query->orWhereRaw('LOWER(name) LIKE ?', ['%'.$this->escapeLike(mb_strtolower($word)).'%']);
                }

                $query->orWhereHas(
                    'enrollments',
                    fn ($enrollment) => $enrollment->where('enrollment_number', 'like', '%'.$roll.'%'),
                );

                if (filled($digits) && strlen($digits) >= 4) {
                    $query->orWhere('mobile', 'like', '%'.$digits.'%')
                        ->orWhere('alternate_mobile', 'like', '%'.$digits.'%');
                }
            });
        $this->classAssignments->constrainStudentsQuery($query, $viewer);

        return $query
            ->orderByRaw("CASE
                WHEN LOWER(name) LIKE ? THEN 0
                WHEN status = ? THEN 1
                WHEN status = ? THEN 2
                ELSE 3
            END", [$like, StudentStatus::Enrolled->value, StudentStatus::Enquiry->value])
            ->orderBy('name')
            ->limit($limit)
            ->get();
    }

    protected function escapeLike(string $value): string
    {
        return str_replace(['%', '_'], ['\\%', '\\_'], $value);
    }
}
