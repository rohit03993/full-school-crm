<?php

namespace App\Services;

use App\Enums\LeadSource;
use App\Enums\RoleName;
use App\Enums\StudentStatus;
use App\Models\Enquiry;
use App\Models\LeadImport;
use App\Models\Student;
use App\Models\User;
use App\Models\Visit;
use App\Support\CrmCacheInvalidator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class UncalledExcelLeadDeleteService
{
    public function __construct(
        protected AuditService $audit,
    ) {}

    public function isSuperAdmin(?User $user): bool
    {
        return $user instanceof User && $user->hasRole(RoleName::SuperAdmin->value);
    }

    /**
     * Excel leads that have never been called, have not visited, and are not in a class.
     *
     * @return Builder<Enquiry>
     */
    public function removableQuery(?int $importId = null): Builder
    {
        $query = Enquiry::query()->where('lead_source', LeadSource::SchoolList);

        if ($importId !== null) {
            $query->where('lead_import_id', $importId);
        }

        $query->whereHas('student', function (Builder $student): void {
            $student->where('total_calls', 0)
                ->whereNotIn('status', [
                    StudentStatus::Enrolled->value,
                    StudentStatus::Completed->value,
                    StudentStatus::Dropped->value,
                ])
                ->whereDoesntHave('calls')
                ->whereDoesntHave('enrollments')
                ->whereDoesntHave('admissions')
                ->whereDoesntHave('attendances');

            foreach (['payments', 'batch_students', 'activity_attendances', 'student_marksheets'] as $table) {
                $this->withoutRowsIn($student, $table);
            }
        });

        $query->whereDoesntHave('visits', function (Builder $visit): void {
            $visit->where(function (Builder $real): void {
                $real->whereNotNull('campus_purpose')
                    ->orWhereNotNull('campus_outcome')
                    ->orWhere(function (Builder $note): void {
                        $note->where(function (Builder $remarks): void {
                            $remarks->whereNull('remarks')
                                ->orWhere('remarks', '!=', Visit::SCHOOL_LIST_IMPORT_REMARKS);
                        })->where(function (Builder $summary): void {
                            $summary->whereNull('discussion_summary')
                                ->orWhere('discussion_summary', 'not like', 'School list import.%');
                        });
                    });
            });
        });

        return $query;
    }

    /**
     * @return array{removable: int, kept: int}
     */
    public function previewIds(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $removable = 0;

        foreach (array_chunk($ids, 500) as $chunk) {
            $removable += (clone $this->removableQuery())
                ->whereIn('enquiries.id', $chunk)
                ->count();
        }

        return [
            'removable' => $removable,
            'kept' => count($ids) - $removable,
        ];
    }

    /**
     * @param  Builder<Enquiry>|null  $query
     * @return array{removable: int, kept: int}
     */
    public function previewQuery(?Builder $query): array
    {
        if ($query === null) {
            return ['removable' => 0, 'kept' => 0];
        }

        $ids = (clone $query)->reorder()->select('enquiries.id')->pluck('enquiries.id')->all();

        return $this->previewIds($ids);
    }

    /**
     * @param  list<int>  $ids
     * @return array{removed: int, kept: int}
     */
    public function deleteIds(User $actor, array $ids, ?string $reason = null): array
    {
        $this->assertSuperAdmin($actor);

        $ids = array_values(array_unique(array_map('intval', $ids)));
        $removed = 0;

        foreach (array_chunk($ids, 200) as $chunk) {
            $removed += $this->deleteQuery(
                $this->removableQuery()->whereIn('enquiries.id', $chunk),
            );
        }

        $this->finish($actor, $removed, count($ids) - $removed, $reason);

        return [
            'removed' => $removed,
            'kept' => count($ids) - $removed,
        ];
    }

    /**
     * @return array{removed: int, kept: int}
     */
    public function deleteImport(User $actor, LeadImport $import): array
    {
        $this->assertSuperAdmin($actor);

        $total = Enquiry::query()->where('lead_import_id', $import->id)->count();
        $ids = $this->removableQuery($import->id)->pluck('enquiries.id')->all();
        $removed = 0;

        foreach (array_chunk($ids, 200) as $chunk) {
            $removed += $this->deleteQuery(Enquiry::query()->whereIn('enquiries.id', $chunk));
        }

        $this->finish($actor, $removed, $total - $removed, 'File: '.$import->original_filename);

        return [
            'removed' => $removed,
            'kept' => $total - $removed,
        ];
    }

    /**
     * @param  Builder<Enquiry>  $query
     */
    protected function deleteQuery(Builder $query): int
    {
        $removed = 0;
        $enquiries = (clone $query)->reorder()->get();

        StudentRecordGuard::bypass(function () use ($enquiries, &$removed): void {
            DB::transaction(function () use ($enquiries, &$removed): void {
                foreach ($enquiries as $enquiry) {
                    if ($this->deleteOne($enquiry)) {
                        $removed++;
                    }
                }
            });
        });

        return $removed;
    }

    protected function deleteOne(Enquiry $enquiry): bool
    {
        $student = Student::query()->whereKey($enquiry->student_id)->lockForUpdate()->first();

        if ($student instanceof Student && ! $this->studentStillUnused($student)) {
            return false;
        }

        Visit::query()->where('enquiry_id', $enquiry->id)->delete();
        $enquiry->forceDelete();

        if (! $student instanceof Student) {
            return true;
        }

        $others = Enquiry::withTrashed()
            ->where('student_id', $student->id)
            ->exists();

        if ($others) {
            return true;
        }

        Visit::query()->where('student_id', $student->id)->delete();
        $student->forceDelete();

        return true;
    }

    protected function studentStillUnused(Student $student): bool
    {
        if ((int) $student->total_calls > 0 || $student->calls()->exists()) {
            return false;
        }

        if (in_array($student->status, [StudentStatus::Enrolled, StudentStatus::Completed, StudentStatus::Dropped], true)) {
            return false;
        }

        return ! $student->enrollments()->exists()
            && ! $student->admissions()->exists()
            && ! $student->attendances()->exists();
    }

    protected function withoutRowsIn(Builder $student, string $table): void
    {
        if (! Schema::hasTable($table)) {
            return;
        }

        $student->whereNotExists(function ($query) use ($table): void {
            $query->selectRaw('1')
                ->from($table)
                ->whereColumn($table.'.student_id', 'students.id');
        });
    }

    protected function finish(User $actor, int $removed, int $kept, ?string $reason): void
    {
        if ($removed === 0 && $kept === 0) {
            return;
        }

        $this->audit->log(
            action: 'Uncalled Excel leads removed',
            oldValues: [
                'removed' => $removed,
                'kept' => $kept,
            ],
            reason: $reason,
            user: $actor,
        );

        CrmCacheInvalidator::afterEnquiryChange();
        CrmCacheInvalidator::afterBulkImport();
    }

    protected function assertSuperAdmin(User $actor): void
    {
        if (! $this->isSuperAdmin($actor)) {
            throw ValidationException::withMessages([
                'lead' => 'Only Super Admin can remove Excel leads.',
            ]);
        }
    }
}
