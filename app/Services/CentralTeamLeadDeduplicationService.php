<?php

namespace App\Services;

use App\Enums\LeadSource;
use App\Enums\StudentStatus;
use App\Models\Enquiry;
use App\Models\Student;
use App\Models\StudentCall;
use App\Models\Visit;
use App\Support\CrmCacheInvalidator;
use App\Support\IndianMobileNumber;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CentralTeamLeadDeduplicationService
{
    /**
     * Count how many duplicate active Central Team enquiries can be safely merged.
     */
    public function countDuplicateEnquiries(): int
    {
        return $this->findDuplicateGroups()->sum(fn (Collection $group): int => max(0, $group->count() - 1));
    }

    /**
     * Safely merge duplicate active Central Team enquiries that share the same 10-digit mobile.
     * Preserves all captured fields, metadata, latest modified timestamp, and any manual calls/visits.
     * Never deletes enrolled/protected students or students with admissions/fees/attendance.
     *
     * @return array{groups_merged: int, duplicates_removed: int, students_cleaned: int}
     */
    public function deduplicate(): array
    {
        $groups = $this->findDuplicateGroups();

        if ($groups->isEmpty()) {
            return [
                'groups_merged' => 0,
                'duplicates_removed' => 0,
                'students_cleaned' => 0,
            ];
        }

        $groupsMerged = 0;
        $duplicatesRemoved = 0;
        $studentsCleaned = 0;

        foreach ($groups as $enquiries) {
            DB::transaction(function () use ($enquiries, &$groupsMerged, &$duplicatesRemoved, &$studentsCleaned): void {
                $sorted = $enquiries->sortByDesc(function (Enquiry $e): array {
                    $student = $e->student;
                    $manualCalls = $student ? $student->calls()->count() : 0;
                    $manualVisits = $e->visits()
                        ->where(function ($q): void {
                            $q->whereNull('remarks')
                                ->orWhere('remarks', 'not like', Visit::LEADSQUARED_SYNC_REMARKS_PREFIX.'%');
                        })
                        ->count();
                    $metaSize = is_array($e->leadsquared_meta) ? count($e->leadsquared_meta) : 0;

                    return [
                        $e->calling_assigned_at !== null ? 1 : 0,
                        $manualCalls,
                        $manualVisits,
                        $metaSize,
                        $e->leadsquared_modified_at?->timestamp ?? 0,
                        -$e->id, // prefer lower enquiry ID as tie-breaker
                    ];
                })->values();

                /** @var Enquiry $keeper */
                $keeper = $sorted->first();
                $keeperStudent = $keeper->student;

                if (! $keeperStudent instanceof Student) {
                    return;
                }

                $duplicates = $sorted->slice(1);
                $didMergeAny = false;

                foreach ($duplicates as $duplicate) {
                    /** @var Enquiry $duplicate */
                    $dupStudent = $duplicate->student;

                    if ($dupStudent instanceof Student && $dupStudent->id !== $keeperStudent->id && $this->isProtectedStudent($dupStudent)) {
                        continue;
                    }

                    $this->mergeEnquiryData($keeper, $duplicate);

                    if ($dupStudent instanceof Student && $dupStudent->id !== $keeperStudent->id) {
                        $this->mergeStudentFields($keeperStudent, $dupStudent);

                        // Move any manual calls/visits to keeper so zero history is lost
                        StudentCall::query()
                            ->where('student_id', $dupStudent->id)
                            ->update([
                                'student_id' => $keeperStudent->id,
                                'enquiry_id' => $keeper->id,
                            ]);

                        Visit::query()
                            ->where('enquiry_id', $duplicate->id)
                            ->where(function ($q): void {
                                $q->whereNull('remarks')
                                    ->orWhere('remarks', 'not like', Visit::LEADSQUARED_SYNC_REMARKS_PREFIX.'%');
                            })
                            ->update([
                                'student_id' => $keeperStudent->id,
                                'enquiry_id' => $keeper->id,
                            ]);
                    }

                    // Remove duplicate auto-sync note visits & soft-delete duplicate enquiry
                    Visit::query()
                        ->where('enquiry_id', $duplicate->id)
                        ->where('remarks', 'like', Visit::LEADSQUARED_SYNC_REMARKS_PREFIX.'%')
                        ->delete();

                    $duplicate->delete();
                    $duplicatesRemoved++;
                    $didMergeAny = true;

                    if ($dupStudent instanceof Student && $dupStudent->id !== $keeperStudent->id && $this->canSoftDeleteOrphanStudent($dupStudent)) {
                        $dupStudent->delete();
                        $studentsCleaned++;
                    }
                }

                if ($didMergeAny) {
                    $groupsMerged++;
                }
            });
        }

        if ($duplicatesRemoved > 0) {
            CrmCacheInvalidator::afterEnquiryChange();
        }

        return [
            'groups_merged' => $groupsMerged,
            'duplicates_removed' => $duplicatesRemoved,
            'students_cleaned' => $studentsCleaned,
        ];
    }

    /**
     * Memory-safe two-pass duplicate finder: streams lightweight (id, mobile) pairs in 500-row chunks
     * so 50,000+ leads never exhaust PHP RAM, then loads full models ONLY for actual duplicate groups.
     *
     * @return Collection<string, Collection<int, Enquiry>>
     */
    protected function findDuplicateGroups(): Collection
    {
        /** @var array<string, list<int>> $idsByMobile */
        $idsByMobile = [];

        Enquiry::query()
            ->activeLeads()
            ->where('enquiries.lead_source', LeadSource::LeadSquared->value)
            ->join('students', 'students.id', '=', 'enquiries.student_id')
            ->whereNull('students.deleted_at')
            ->select(['enquiries.id', 'students.mobile'])
            ->orderBy('enquiries.id')
            ->chunkById(500, function ($rows) use (&$idsByMobile): void {
                foreach ($rows as $row) {
                    $normalized = IndianMobileNumber::normalize((string) ($row->mobile ?? ''));

                    if ($normalized === null) {
                        continue;
                    }

                    $idsByMobile[$normalized][] = (int) $row->id;
                }
            }, 'enquiries.id', 'id');

        $duplicateIds = [];

        foreach ($idsByMobile as $mobile => $ids) {
            if (count($ids) > 1) {
                foreach ($ids as $id) {
                    $duplicateIds[] = $id;
                }
            }
        }

        if ($duplicateIds === []) {
            return collect();
        }

        return Enquiry::query()
            ->whereIn('id', $duplicateIds)
            ->with('student')
            ->orderBy('id')
            ->get()
            ->filter(fn (Enquiry $e): bool => $e->student instanceof Student && IndianMobileNumber::normalize((string) $e->student->mobile) !== null)
            ->groupBy(fn (Enquiry $e): string => (string) IndianMobileNumber::normalize((string) $e->student->mobile))
            ->filter(fn (Collection $group): bool => $group->count() > 1);
    }

    protected function mergeEnquiryData(Enquiry $keeper, Enquiry $duplicate): void
    {
        $keeperMeta = is_array($keeper->leadsquared_meta) ? $keeper->leadsquared_meta : [];
        $dupMeta = is_array($duplicate->leadsquared_meta) ? $duplicate->leadsquared_meta : [];

        $mergedMeta = $keeperMeta;
        foreach ($dupMeta as $k => $v) {
            if ($k === 'extra_columns' && is_array($v)) {
                $mergedMeta['extra_columns'] = array_merge(
                    $v,
                    is_array($keeperMeta['extra_columns'] ?? null) ? $keeperMeta['extra_columns'] : [],
                );

                continue;
            }

            if ($k === 'views_seen' && is_array($v)) {
                $mergedMeta['views_seen'] = array_values(array_unique(array_merge(
                    is_array($keeperMeta['views_seen'] ?? null) ? $keeperMeta['views_seen'] : [],
                    $v,
                )));

                continue;
            }

            if ((! isset($mergedMeta[$k]) || $mergedMeta[$k] === '' || $mergedMeta[$k] === null || $mergedMeta[$k] === []) && $v !== null && $v !== '' && $v !== []) {
                $mergedMeta[$k] = $v;
            }
        }

        $updates = [
            'leadsquared_meta' => $mergedMeta,
        ];

        if (blank($keeper->leadsquared_prospect_id) && filled($duplicate->leadsquared_prospect_id)) {
            $updates['leadsquared_prospect_id'] = $duplicate->leadsquared_prospect_id;
        }

        if ($keeper->lead_class_tag_id === null && $duplicate->lead_class_tag_id !== null) {
            $updates['lead_class_tag_id'] = $duplicate->lead_class_tag_id;
        }

        if ($keeper->lead_school_tag_id === null && $duplicate->lead_school_tag_id !== null) {
            $updates['lead_school_tag_id'] = $duplicate->lead_school_tag_id;
        }

        $dupMod = $duplicate->leadsquared_modified_at;
        if ($dupMod instanceof Carbon && ($keeper->leadsquared_modified_at === null || $dupMod->greaterThan($keeper->leadsquared_modified_at))) {
            $updates['leadsquared_modified_at'] = $dupMod;
        }

        $dupCreated = $duplicate->leadsquared_created_at;
        if ($dupCreated instanceof Carbon && ($keeper->leadsquared_created_at === null || $dupCreated->lessThan($keeper->leadsquared_created_at))) {
            $updates['leadsquared_created_at'] = $dupCreated;
        }

        $keeper->forceFill($updates)->save();
    }

    protected function mergeStudentFields(Student $keeper, Student $duplicate): void
    {
        $updates = [];

        foreach (['father_name', 'email', 'alternate_mobile', 'city', 'state', 'address', 'pincode'] as $field) {
            if (blank($keeper->{$field}) && filled($duplicate->{$field})) {
                $updates[$field] = $duplicate->{$field};
            }
        }

        $keeperNameLower = mb_strtolower(trim((string) $keeper->name));
        $dupNameLower = mb_strtolower(trim((string) $duplicate->name));
        $placeholders = ['', 'leadsquared lead', 'central team lead', 'student', 'unknown', 'na', 'n/a', '-'];

        if (in_array($keeperNameLower, $placeholders, true) && ! in_array($dupNameLower, $placeholders, true)) {
            $updates['name'] = $duplicate->name;
        }

        if ($updates !== []) {
            $keeper->update($updates);
        }
    }

    protected function isProtectedStudent(Student $student): bool
    {
        if (in_array($student->status, [
            StudentStatus::Enrolled,
            StudentStatus::Completed,
            StudentStatus::Dropped,
            StudentStatus::Approved,
            StudentStatus::AdmissionSubmitted,
            StudentStatus::VerificationPending,
        ], true)) {
            return true;
        }

        if ($student->enrollments()->exists() || $student->admissions()->exists()) {
            return true;
        }

        foreach (['payments', 'attendances', 'batch_students', 'student_marksheets'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->where('student_id', $student->id)->exists()) {
                return true;
            }
        }

        return false;
    }

    protected function canSoftDeleteOrphanStudent(Student $student): bool
    {
        if ($this->isProtectedStudent($student)) {
            return false;
        }

        if ($student->enquiries()->exists()) {
            return false;
        }

        if ($student->calls()->exists() || $student->visits()->exists()) {
            return false;
        }

        return true;
    }
}
