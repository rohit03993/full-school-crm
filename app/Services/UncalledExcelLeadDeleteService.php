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

    /**
     * @return array{title: string, body: string, warning: bool}
     */
    public function resultNotice(int $removed, int $kept): array
    {
        if ($removed > 0) {
            return [
                'title' => 'Excel leads removed',
                'body' => $removed.' Excel leads removed. '.$kept.' stayed. A lead stays when someone has already called, the family has visited, the child has joined, or the lead did not come from Excel.',
                'warning' => false,
            ];
        }

        return [
            'title' => 'No Excel leads removed',
            'body' => '0 leads removed. '.$kept.' stayed. This button removes only an Excel school list that nobody has called. Website, walk-in, and other leads stay on All leads.',
            'warning' => true,
        ];
    }

    /**
     * @return array{title: string, body: string, warning: bool}
     */
    public function leadResultNotice(int $removed, int $kept): array
    {
        if ($removed > 0) {
            return [
                'title' => 'Leads deleted',
                'body' => $removed.' leads removed. '.$kept.' stayed. A lead stays only when the child has joined, fees are saved, or attendance is saved.',
                'warning' => false,
            ];
        }

        return [
            'title' => 'No leads removed',
            'body' => '0 leads removed. '.$kept.' stayed. Those children have joined, have fees, or have attendance.',
            'warning' => true,
        ];
    }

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
     * Any lead that is not already a joined child.
     * Website, Excel, and office leads are included.
     * A call or the first enquiry visit does not keep the lead.
     *
     * @return Builder<Enquiry>
     */
    public function deletableLeadQuery(): Builder
    {
        return Enquiry::query()->whereHas('student', function (Builder $student): void {
            $student->whereNotIn('status', [
                StudentStatus::Enrolled->value,
                StudentStatus::Completed->value,
                StudentStatus::Dropped->value,
            ])
                ->whereDoesntHave('enrollments')
                ->whereDoesntHave('admissions')
                ->whereDoesntHave('attendances');

            foreach (['payments', 'batch_students', 'activity_attendances', 'student_marksheets'] as $table) {
                $this->withoutRowsIn($student, $table);
            }
        });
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
     * @return array{removable: int, kept: int}
     */
    public function previewLeadIds(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $removable = 0;

        foreach (array_chunk($ids, 500) as $chunk) {
            $removable += (clone $this->deletableLeadQuery())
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
    public function previewLeadQuery(?Builder $query): array
    {
        if ($query === null) {
            return ['removable' => 0, 'kept' => 0];
        }

        $ids = (clone $query)->reorder()->select('enquiries.id')->pluck('enquiries.id')->all();

        return $this->previewLeadIds($ids);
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
     * Super Admin removes every selected lead, from any source.
     * A joined child, saved fees, or attendance stays.
     *
     * @param  list<int>  $ids
     * @return array{removed: int, kept: int}
     */
    public function deleteLeadIds(User $actor, array $ids, ?string $reason = null): array
    {
        $this->assertSuperAdmin($actor);

        $ids = array_values(array_unique(array_map('intval', $ids)));
        $removed = 0;

        foreach (array_chunk($ids, 200) as $chunk) {
            $removed += $this->deleteQuery(
                $this->deletableLeadQuery()->whereIn('enquiries.id', $chunk),
                true,
            );
        }

        $this->finish($actor, $removed, count($ids) - $removed, $reason, 'Leads removed');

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
    protected function deleteQuery(Builder $query, bool $withCallHistory = false): int
    {
        $removed = 0;
        $enquiries = (clone $query)->reorder()->get();

        StudentRecordGuard::bypass(function () use ($enquiries, &$removed, $withCallHistory): void {
            DB::transaction(function () use ($enquiries, &$removed, $withCallHistory): void {
                foreach ($enquiries as $enquiry) {
                    if ($this->deleteOne($enquiry, $withCallHistory)) {
                        $removed++;
                    }
                }
            });
        });

        return $removed;
    }

    protected function deleteOne(Enquiry $enquiry, bool $withCallHistory = false): bool
    {
        $student = Student::query()->whereKey($enquiry->student_id)->lockForUpdate()->first();

        if ($student instanceof Student && ! $this->studentStillUnused($student, $withCallHistory)) {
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

    protected function studentStillUnused(Student $student, bool $withCallHistory = false): bool
    {
        if (! $withCallHistory && ((int) $student->total_calls > 0 || $student->calls()->exists())) {
            return false;
        }

        if (in_array($student->status, [StudentStatus::Enrolled, StudentStatus::Completed, StudentStatus::Dropped], true)) {
            return false;
        }

        if ($student->enrollments()->exists()
            || $student->admissions()->exists()
            || $student->attendances()->exists()) {
            return false;
        }

        foreach (['payments', 'batch_students', 'activity_attendances', 'student_marksheets'] as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            $hasRow = DB::table($table)->where('student_id', $student->id)->exists();

            if ($hasRow) {
                return false;
            }
        }

        return true;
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

    protected function finish(User $actor, int $removed, int $kept, ?string $reason, string $action = 'Uncalled Excel leads removed'): void
    {
        if ($removed === 0 && $kept === 0) {
            return;
        }

        $this->audit->log(
            action: $action,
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
                'lead' => 'Only Super Admin can delete leads.',
            ]);
        }
    }
}
