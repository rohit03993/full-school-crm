<?php

namespace App\Services;

use App\Enums\CourseStatus;
use App\Enums\LeadSource;
use App\Enums\LeadTagKind;
use App\Enums\StudentStatus;
use App\Enums\VisitStatus;
use App\Models\Course;
use App\Models\Enquiry;
use App\Models\LeadSquaredSyncRun;
use App\Models\LeadTag;
use App\Models\Student;
use App\Models\Visit;
use App\Support\CrmCacheInvalidator;
use App\Support\DefaultCourse;
use App\Support\IndianMobileNumber;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

class LeadSquaredSyncService
{
    public const MAX_BATCH_SIZE = 500;

    public function __construct(
        protected EnquiryService $enquiries,
        protected LeadSquaredSyncSettingsService $settings,
        protected StudentRecordGuard $recordGuard,
    ) {}

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{
     *     run_id: int,
     *     received: int,
     *     created: int,
     *     existing_noted: int,
     *     already_synced: int,
     *     updated: int,
     *     enrolled_noted: int,
     *     invalid: int,
     *     samples: list<array<string, mixed>>,
     * }
     */
    public function syncBatch(
        array $rows,
        ?string $sourceUrl = null,
        ?string $syncedByLabel = null,
    ): array {
        $rows = $this->deduplicateBatchRows(array_slice($rows, 0, self::MAX_BATCH_SIZE));

        $created = 0;
        $existingNoted = 0;
        $alreadySynced = 0;
        $updated = 0;
        $enrolledNoted = 0;
        $invalid = 0;
        $samples = [];
        $changedAny = false;

        foreach ($rows as $row) {
            if (! is_array($row)) {
                $invalid++;

                continue;
            }

            $result = $this->syncOne($row);

            match ($result['status']) {
                'created' => $created++,
                'existing_noted' => $existingNoted++,
                'updated' => $updated++,
                'already_synced' => $alreadySynced++,
                'enrolled_noted' => $enrolledNoted++,
                default => $invalid++,
            };

            if (in_array($result['status'], ['created', 'existing_noted', 'updated', 'enrolled_noted'], true)) {
                $changedAny = true;
            }

            if ($result['status'] === 'invalid' || count($samples) < 25) {
                if (count($samples) < 60) {
                    $samples[] = [
                        'status' => $result['status'],
                        'name' => $result['name'],
                        'mobile' => $result['mobile'],
                        'enquiry_number' => $result['enquiry_number'],
                        'reason' => $result['reason'],
                    ];
                }
            }
        }

        if ($changedAny) {
            CrmCacheInvalidator::afterEnquiryChange();
        }

        $run = LeadSquaredSyncRun::query()->create([
            'source_url' => $this->truncate($sourceUrl, 500),
            'synced_by_label' => $this->truncate($syncedByLabel, 120),
            'received_count' => count($rows),
            'created_count' => $created,
            'existing_noted_count' => $existingNoted,
            'already_synced_count' => $alreadySynced + $updated,
            'enrolled_noted_count' => $enrolledNoted,
            'invalid_count' => $invalid,
            'sample_results' => $samples,
        ]);

        $this->settings->markSyncedNow();

        return [
            'run_id' => $run->id,
            'received' => count($rows),
            'created' => $created,
            'existing_noted' => $existingNoted,
            'already_synced' => $alreadySynced,
            'updated' => $updated,
            'enrolled_noted' => $enrolledNoted,
            'invalid' => $invalid,
            'samples' => $samples,
        ];
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array{
     *     status: 'created'|'existing_noted'|'updated'|'already_synced'|'enrolled_noted'|'invalid',
     *     name: ?string,
     *     mobile: ?string,
     *     enquiry_number: ?string,
     *     reason: ?string,
     * }
     */
    public function syncOne(array $raw): array
    {
        $lead = $this->normalizeRow($raw);

        if ($lead['mobile'] === null) {
            return [
                'status' => 'invalid',
                'name' => $lead['student_name'],
                'mobile' => $this->cleanText($raw['phone'] ?? $raw['mobile'] ?? null),
                'enquiry_number' => null,
                'reason' => 'Valid 10-digit Indian mobile number is required.',
            ];
        }

        $mobile = $lead['mobile'];

        return $this->withMobileLock($mobile, fn (): array => $this->syncNormalizedLead($lead, $mobile));
    }

    /**
     * @param  array<string, mixed>  $lead
     * @return array{
     *     status: 'created'|'existing_noted'|'updated'|'already_synced'|'enrolled_noted'|'invalid',
     *     name: ?string,
     *     mobile: ?string,
     *     enquiry_number: ?string,
     *     reason: ?string,
     * }
     */
    protected function syncNormalizedLead(array $lead, string $mobile): array
    {
        $prospectKey = $lead['prospect_id'] ?? ('mobile:'.$mobile);
        $meta = $this->metaPayload($lead);

        if ($lead['prospect_id'] !== null) {
            $byProspect = Enquiry::query()
                ->with('student')
                ->where('leadsquared_prospect_id', $lead['prospect_id'])
                ->first();

            if ($byProspect instanceof Enquiry) {
                $didEnrich = $this->enrichLinkedEnquiry($byProspect, $lead, $prospectKey, $meta);

                return [
                    'status' => $didEnrich ? 'updated' : 'already_synced',
                    'name' => $byProspect->student?->name ?? $lead['student_name'],
                    'mobile' => $mobile,
                    'enquiry_number' => $byProspect->enquiry_number,
                    'reason' => $didEnrich
                        ? 'Updated Central Team details on existing synced lead.'
                        : 'Already synced from Central Team.',
                ];
            }
        }

        // Also check any existing enquiry attached to ANY student with this mobile number
        $existingEnquiryByMobile = Enquiry::query()
            ->with('student')
            ->whereHas('student', function ($query) use ($mobile): void {
                $query->where('mobile', $mobile)
                    ->orWhere('alternate_mobile', $mobile);
            })
            ->orderByDesc('id')
            ->first();

        if ($existingEnquiryByMobile instanceof Enquiry && $existingEnquiryByMobile->student instanceof Student) {
            return $this->handleExistingStudent($existingEnquiryByMobile->student, $lead, $prospectKey, $meta);
        }

        $student = $this->findStudentByMobile($mobile);

        if ($student instanceof Student) {
            return $this->handleExistingStudent($student, $lead, $prospectKey, $meta);
        }

        try {
            $enquiry = $this->enquiries->create([
                'name' => $lead['student_name'],
                'father_name' => $lead['father_name'],
                'email' => $lead['email'],
                'mobile' => $mobile,
                'alternate_mobile' => $lead['alternate_mobile'],
                'address' => $lead['address'],
                'pincode' => $lead['pincode'],
                'city' => $lead['city'],
                'state' => $lead['state'],
                'course_id' => $this->resolveCourseId($lead['course']),
                'meeting_with_user_id' => null,
                'visit_status' => VisitStatus::Interested->value,
                'discussion_summary' => $this->newLeadSummary($lead),
                'remarks' => Visit::LEADSQUARED_SYNC_REMARKS_PREFIX.$prospectKey,
            ], null, LeadSource::LeadSquared);
        } catch (ValidationException $exception) {
            $message = collect($exception->errors())->flatten()->first();

            return [
                'status' => 'invalid',
                'name' => $lead['student_name'],
                'mobile' => $mobile,
                'enquiry_number' => null,
                'reason' => is_string($message) ? $message : 'Lead could not be saved.',
            ];
        }

        $enquiry->forceFill([
            'leadsquared_prospect_id' => $prospectKey,
            'leadsquared_meta' => $meta,
            'leadsquared_modified_at' => $lead['source_modified_at'],
            'leadsquared_created_at' => $lead['source_created_at'],
            'lead_class_tag_id' => $this->resolveClassTagId($lead['current_class']),
            'lead_school_tag_id' => $this->resolveSchoolTagId($lead['school_name']),
        ])->save();

        return [
            'status' => 'created',
            'name' => $lead['student_name'],
            'mobile' => $mobile,
            'enquiry_number' => $enquiry->enquiry_number,
            'reason' => 'Created as unassigned Central Team lead.',
        ];
    }

    /**
     * @param  array<string, mixed>  $lead
     * @param  array<string, mixed>  $meta
     * @return array{
     *     status: 'created'|'existing_noted'|'updated'|'already_synced'|'enrolled_noted'|'invalid',
     *     name: ?string,
     *     mobile: ?string,
     *     enquiry_number: ?string,
     *     reason: ?string,
     * }
     */
    protected function handleExistingStudent(
        Student $student,
        array $lead,
        string $prospectKey,
        array $meta,
    ): array {
        $mobile = (string) $lead['mobile'];
        $existingEnquiry = $student->enquiries()
            ->orderByDesc('id')
            ->first();

        $isProtectedStudent = $this->isProtectedStudent($student);

        if ($isProtectedStudent && ! ($existingEnquiry instanceof Enquiry && $existingEnquiry->latest_visit_status !== VisitStatus::Joined)) {
            $hadCentralTeamMeta = is_array($student->custom_data['central_team'] ?? null)
                && filled($student->custom_data['central_team']['matched_at'] ?? null);

            $this->storeCentralTeamMetaOnStudent($student, $meta, $prospectKey);

            $alreadyNoted = $student->visits()
                ->where('remarks', 'like', Visit::LEADSQUARED_SYNC_REMARKS_PREFIX.'%')
                ->exists();

            if ($alreadyNoted) {
                return [
                    'status' => 'already_synced',
                    'name' => $student->name,
                    'mobile' => $mobile,
                    'enquiry_number' => $existingEnquiry?->enquiry_number,
                    'reason' => 'Student already linked with Central Team.',
                ];
            }

            if ($this->recordGuard->allows($student, now()->toDateString(), true)) {
                Visit::query()->create([
                    'student_id' => $student->id,
                    'enquiry_id' => $existingEnquiry?->id,
                    'visit_date' => now()->toDateString(),
                    'staff_user_id' => null,
                    'discussion_summary' => $this->duplicateNoteSummary($lead, true),
                    'remarks' => Visit::LEADSQUARED_SYNC_REMARKS_PREFIX.$prospectKey,
                    'status' => $existingEnquiry?->latest_visit_status ?? VisitStatus::Interested,
                ]);

                if ($existingEnquiry instanceof Enquiry && blank($existingEnquiry->leadsquared_prospect_id)) {
                    $existingEnquiry->forceFill([
                        'leadsquared_prospect_id' => $prospectKey,
                        'leadsquared_meta' => $meta,
                        'leadsquared_modified_at' => $lead['source_modified_at'],
                        'leadsquared_created_at' => $lead['source_created_at'],
                    ])->save();
                }

                return [
                    'status' => 'enrolled_noted',
                    'name' => $student->name,
                    'mobile' => $mobile,
                    'enquiry_number' => $existingEnquiry?->enquiry_number,
                    'reason' => 'Already a student in CRM — added CRM + Central Team note.',
                ];
            }

            return [
                'status' => $hadCentralTeamMeta ? 'already_synced' : 'enrolled_noted',
                'name' => $student->name,
                'mobile' => $mobile,
                'enquiry_number' => $existingEnquiry?->enquiry_number,
                'reason' => 'Already an archived/dropped student in CRM — noted in Already Students.',
            ];
        }

        if ($existingEnquiry instanceof Enquiry) {
            $existingEnquiry->setRelation('student', $student);

            $alreadyLinked = $existingEnquiry->lead_source === LeadSource::LeadSquared
                || filled($existingEnquiry->leadsquared_prospect_id)
                || $existingEnquiry->visits()
                    ->where('remarks', 'like', Visit::LEADSQUARED_SYNC_REMARKS_PREFIX.'%')
                    ->exists();

            if ($alreadyLinked) {
                $didEnrich = $this->enrichLinkedEnquiry($existingEnquiry, $lead, $prospectKey, $meta);

                return [
                    'status' => $didEnrich ? 'updated' : 'already_synced',
                    'name' => $student->fresh()?->name ?? $student->name,
                    'mobile' => $mobile,
                    'enquiry_number' => $existingEnquiry->enquiry_number,
                    'reason' => $didEnrich
                        ? 'Updated Central Team details on existing synced lead.'
                        : 'Already in CRM and linked to Central Team.',
                ];
            }

            $this->backfillMissingStudentFields($student, $lead);

            Visit::query()->create([
                'student_id' => $student->id,
                'enquiry_id' => $existingEnquiry->id,
                'visit_date' => now()->toDateString(),
                'staff_user_id' => null,
                'discussion_summary' => $this->duplicateNoteSummary($lead, false),
                'remarks' => Visit::LEADSQUARED_SYNC_REMARKS_PREFIX.$prospectKey,
                'status' => $existingEnquiry->latest_visit_status ?? VisitStatus::Interested,
            ]);

            $enquiryUpdates = [
                'leadsquared_prospect_id' => $prospectKey,
                'leadsquared_meta' => $meta,
            ];

            if ($lead['source_modified_at'] instanceof Carbon) {
                $enquiryUpdates['leadsquared_modified_at'] = $lead['source_modified_at'];
            }

            if ($lead['source_created_at'] instanceof Carbon) {
                $enquiryUpdates['leadsquared_created_at'] = $lead['source_created_at'];
            }

            if ($existingEnquiry->lead_class_tag_id === null) {
                $classTagId = $this->resolveClassTagId($lead['current_class']);

                if ($classTagId !== null) {
                    $enquiryUpdates['lead_class_tag_id'] = $classTagId;
                }
            }

            if ($existingEnquiry->lead_school_tag_id === null) {
                $schoolTagId = $this->resolveSchoolTagId($lead['school_name']);

                if ($schoolTagId !== null) {
                    $enquiryUpdates['lead_school_tag_id'] = $schoolTagId;
                }
            }

            $existingEnquiry->forceFill($enquiryUpdates)->save();

            return [
                'status' => 'existing_noted',
                'name' => $student->name,
                'mobile' => $mobile,
                'enquiry_number' => $existingEnquiry->enquiry_number,
                'reason' => 'Already in CRM — added note that lead is on CRM & Central Team.',
            ];
        }

        // Student exists without any enquiry and is not enrolled/protected: create an unassigned enquiry.
        $this->backfillMissingStudentFields($student, $lead);

        $enquiry = $this->enquiries->create([
            'name' => $this->bestStudentName($student->name, $lead['student_name']),
            'father_name' => $student->father_name ?: $lead['father_name'],
            'email' => $student->email ?: $lead['email'],
            'mobile' => $mobile,
            'alternate_mobile' => $student->alternate_mobile ?: $lead['alternate_mobile'],
            'address' => $student->address ?: $lead['address'],
            'pincode' => $student->pincode ?: $lead['pincode'],
            'city' => $student->city ?: $lead['city'],
            'state' => $student->state ?: $lead['state'],
            'course_id' => $this->resolveCourseId($lead['course']),
            'meeting_with_user_id' => null,
            'visit_status' => VisitStatus::Interested->value,
            'discussion_summary' => $this->newLeadSummary($lead),
            'remarks' => Visit::LEADSQUARED_SYNC_REMARKS_PREFIX.$prospectKey,
        ], null, LeadSource::LeadSquared);

        $enquiry->forceFill([
            'leadsquared_prospect_id' => $prospectKey,
            'leadsquared_meta' => $meta,
            'leadsquared_modified_at' => $lead['source_modified_at'],
            'leadsquared_created_at' => $lead['source_created_at'],
            'lead_class_tag_id' => $this->resolveClassTagId($lead['current_class']),
            'lead_school_tag_id' => $this->resolveSchoolTagId($lead['school_name']),
        ])->save();

        return [
            'status' => 'created',
            'name' => $student->fresh()?->name ?? $lead['student_name'],
            'mobile' => $mobile,
            'enquiry_number' => $enquiry->enquiry_number,
            'reason' => 'Created as unassigned Central Team lead.',
        ];
    }

    /**
     * Enrich an already-linked LeadSquared enquiry in place without creating duplicates.
     *
     * @param  array<string, mixed>  $lead
     * @param  array<string, mixed>  $meta
     */
    protected function enrichLinkedEnquiry(
        Enquiry $enquiry,
        array $lead,
        string $prospectKey,
        array $meta,
    ): bool {
        $changed = false;
        $student = $enquiry->relationLoaded('student') ? $enquiry->student : $enquiry->student()->first();

        if ($student instanceof Student) {
            $changed = $this->backfillMissingStudentFields($student, $lead) || $changed;
        }

        $updates = [];

        if (
            filled($lead['prospect_id'])
            && (blank($enquiry->leadsquared_prospect_id)
                || str_starts_with((string) $enquiry->leadsquared_prospect_id, 'mobile:'))
        ) {
            $updates['leadsquared_prospect_id'] = $prospectKey;
        }

        if ($enquiry->lead_class_tag_id === null) {
            $classTagId = $this->resolveClassTagId($lead['current_class']);

            if ($classTagId !== null) {
                $updates['lead_class_tag_id'] = $classTagId;
            }
        }

        if ($enquiry->lead_school_tag_id === null) {
            $schoolTagId = $this->resolveSchoolTagId($lead['school_name']);

            if ($schoolTagId !== null) {
                $updates['lead_school_tag_id'] = $schoolTagId;
            }
        }

        if (filled($lead['course']) && $enquiry->course_id === DefaultCourse::undecided()->id) {
            $resolvedCourseId = $this->resolveCourseId($lead['course']);

            if ($resolvedCourseId !== $enquiry->course_id) {
                $updates['course_id'] = $resolvedCourseId;
            }
        }

        $existingMeta = is_array($enquiry->leadsquared_meta) ? $enquiry->leadsquared_meta : [];
        $existingExtra = is_array($existingMeta['extra_columns'] ?? null) ? $existingMeta['extra_columns'] : [];
        $incomingNonEmpty = array_filter($meta, fn ($v, $k): bool => $k !== 'last_seen_at' && $v !== null && $v !== '' && $v !== [], ARRAY_FILTER_USE_BOTH);
        $mergedMeta = array_merge($existingMeta, $incomingNonEmpty);

        if ($existingExtra !== [] || is_array($incomingNonEmpty['extra_columns'] ?? null)) {
            $mergedMeta['extra_columns'] = array_merge(
                $existingExtra,
                is_array($incomingNonEmpty['extra_columns'] ?? null) ? $incomingNonEmpty['extra_columns'] : [],
            );
        }

        $viewsSeen = array_values(array_unique(array_filter(array_merge(
            is_array($existingMeta['views_seen'] ?? null) ? $existingMeta['views_seen'] : [],
            filled($existingMeta['page_view'] ?? null) ? [(string) $existingMeta['page_view']] : [],
            filled($incomingNonEmpty['page_view'] ?? null) ? [(string) $incomingNonEmpty['page_view']] : [],
        ))));

        if ($viewsSeen !== []) {
            $mergedMeta['views_seen'] = array_slice($viewsSeen, 0, 10);
        }

        // Track duplicate prospect IDs / duplicate page occurrences on the same mobile
        $dupProspects = is_array($existingMeta['duplicate_prospect_ids'] ?? null) ? $existingMeta['duplicate_prospect_ids'] : [];
        if (is_array($incomingNonEmpty['duplicate_prospect_ids'] ?? null)) {
            $dupProspects = array_merge($dupProspects, $incomingNonEmpty['duplicate_prospect_ids']);
        }
        $existingPid = (string) ($enquiry->leadsquared_prospect_id ?? '');
        $incomingPid = (string) ($lead['prospect_id'] ?? '');
        if (
            $existingPid !== ''
            && $incomingPid !== ''
            && ! str_starts_with($existingPid, 'mobile:')
            && ! str_starts_with($incomingPid, 'mobile:')
            && $existingPid !== $incomingPid
        ) {
            $dupProspects[] = $incomingPid;
        }
        $dupProspects = array_values(array_unique(array_filter($dupProspects)));
        if ($dupProspects !== []) {
            $mergedMeta['duplicate_prospect_ids'] = array_slice($dupProspects, 0, 10);
        }

        $existingDupCount = (int) ($existingMeta['duplicate_count'] ?? 0);
        $incomingDupCount = (int) ($incomingNonEmpty['duplicate_count'] ?? 0);
        $computedDupCount = max($existingDupCount, $incomingDupCount, count($dupProspects));
        if ($computedDupCount > 0) {
            $mergedMeta['duplicate_count'] = $computedDupCount;
        }

        $incomingModifiedAt = $lead['source_modified_at'] ?? null;

        if (
            $incomingModifiedAt instanceof Carbon
            && ($enquiry->leadsquared_modified_at === null || $incomingModifiedAt->greaterThan($enquiry->leadsquared_modified_at))
        ) {
            $updates['leadsquared_modified_at'] = $incomingModifiedAt;
            $changed = true;
        }

        $incomingCreatedAt = $lead['source_created_at'] ?? null;

        if ($incomingCreatedAt instanceof Carbon && $enquiry->leadsquared_created_at === null) {
            $updates['leadsquared_created_at'] = $incomingCreatedAt;
            $changed = true;
        }

        $existingComparable = $existingMeta;
        unset($existingComparable['last_seen_at']);
        $mergedComparable = $mergedMeta;
        unset($mergedComparable['last_seen_at']);

        if ($existingComparable !== $mergedComparable) {
            $changed = true;
        }

        $mergedMeta['last_seen_at'] = now()->toIso8601String();
        $updates['leadsquared_meta'] = $mergedMeta;

        if ($updates !== []) {
            $enquiry->forceFill($updates)->save();
            if (array_key_exists('leadsquared_prospect_id', $updates)
                || array_key_exists('lead_class_tag_id', $updates)
                || array_key_exists('course_id', $updates)
                || array_key_exists('leadsquared_modified_at', $updates)
            ) {
                $changed = true;
            }
        }

        // Update the existing LeadSquared Visit summary in-place when richer details arrive
        if ($changed) {
            $lsqVisit = $enquiry->visits()
                ->where('remarks', 'like', Visit::LEADSQUARED_SYNC_REMARKS_PREFIX.'%')
                ->latest('id')
                ->first();

            if ($lsqVisit instanceof Visit && $student instanceof Student && $this->recordGuard->allows($student, $lsqVisit->visit_date, true)) {
                $mergedLead = $this->mergeLeadWithMeta($lead, $mergedMeta);
                $newSummary = $enquiry->lead_source === LeadSource::LeadSquared
                    ? $this->newLeadSummary($mergedLead)
                    : $this->duplicateNoteSummary($mergedLead, false);

                if ($newSummary !== $lsqVisit->discussion_summary) {
                    $lsqVisit->update(['discussion_summary' => $newSummary]);
                }
            }
        }

        return $changed;
    }

    protected function findStudentByMobile(string $mobile): ?Student
    {
        return Student::query()
            ->where(function ($query) use ($mobile): void {
                $query->where('mobile', $mobile)
                    ->orWhere('alternate_mobile', $mobile);
            })
            ->orderByDesc('id')
            ->first();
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

        return $student->activeEnrollment()->exists();
    }

    /**
     * @param  array<string, mixed>  $lead
     */
    protected function backfillMissingStudentFields(Student $student, array $lead): bool
    {
        if (! $this->recordGuard->allows($student)) {
            return false;
        }

        $updates = [];

        if ($this->isPlaceholderName($student->name) && ! $this->isPlaceholderName($lead['student_name'])) {
            $updates['name'] = $lead['student_name'];
        }

        if (blank($student->email) && filled($lead['email'])) {
            $updates['email'] = $lead['email'];
        }

        if (blank($student->father_name) && filled($lead['father_name'])) {
            $updates['father_name'] = $lead['father_name'];
        }

        if (blank($student->alternate_mobile) && filled($lead['alternate_mobile']) && $lead['alternate_mobile'] !== $student->mobile) {
            $updates['alternate_mobile'] = $lead['alternate_mobile'];
        }

        if (blank($student->city) && filled($lead['city'])) {
            $updates['city'] = $lead['city'];
        }

        if (blank($student->state) && filled($lead['state'])) {
            $updates['state'] = $lead['state'];
        }

        if (blank($student->address) && filled($lead['address'])) {
            $updates['address'] = $lead['address'];
        }

        if (blank($student->pincode) && filled($lead['pincode'])) {
            $updates['pincode'] = $lead['pincode'];
        }

        if ($updates !== []) {
            $student->update($updates);

            return true;
        }

        return false;
    }

    protected function isPlaceholderName(?string $name): bool
    {
        $clean = mb_strtolower(trim((string) $name));

        return $clean === '' || in_array($clean, ['leadsquared lead', 'central team lead', 'student', 'unknown', 'na', 'n/a', '-'], true);
    }

    protected function bestStudentName(?string $existingName, ?string $incomingName): string
    {
        if (! $this->isPlaceholderName($existingName)) {
            return (string) $existingName;
        }

        return filled($incomingName) ? (string) $incomingName : 'Central Team Lead';
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    protected function normalizeRow(array $raw): array
    {
        $mobile = IndianMobileNumber::normalize(
            (string) ($raw['phone'] ?? $raw['mobile'] ?? $raw['student_phone'] ?? '')
        );

        $alternateMobile = IndianMobileNumber::normalize(
            (string) ($raw['alternate_mobile'] ?? $raw['alternate_phone'] ?? '')
        );

        if ($alternateMobile === $mobile) {
            $alternateMobile = null;
        }

        $studentName = $this->cleanText($raw['student_name'] ?? $raw['name'] ?? null);

        if ($studentName === null) {
            $studentName = 'Central Team Lead';
        }

        $emailRaw = $this->cleanText($raw['email'] ?? $raw['students_email'] ?? null);
        $email = $emailRaw !== null && filter_var($emailRaw, FILTER_VALIDATE_EMAIL)
            ? mb_strtolower($emailRaw)
            : null;

        $contactNumber = $this->truncate($this->cleanText($raw['contact_number'] ?? null), 60);
        $prospectId = $this->truncate($this->cleanText($raw['prospect_id'] ?? null), 191);

        if ($prospectId === null && $contactNumber !== null) {
            $prospectId = 'lsq_contact:'.$contactNumber;
        }

        $city = $this->formatPlace($this->cleanText($raw['city'] ?? $raw['place'] ?? null));
        $state = $this->formatPlace($this->cleanText($raw['state'] ?? null));

        $recentNotes = [];

        if (isset($raw['recent_notes']) && is_array($raw['recent_notes'])) {
            foreach (array_slice($raw['recent_notes'], 0, 8) as $note) {
                $cleanNote = $this->truncate($this->cleanText($note), 240);

                if ($cleanNote !== null) {
                    $recentNotes[] = $cleanNote;
                }
            }
        }

        $extraColumns = [];

        if (isset($raw['extra_columns']) && is_array($raw['extra_columns'])) {
            foreach ($raw['extra_columns'] as $colKey => $colVal) {
                if (count($extraColumns) >= 80) {
                    break;
                }

                $cleanKey = $this->truncate($this->cleanText($colKey), 80);
                $cleanVal = $this->truncate($this->cleanText($colVal), 300);

                if ($cleanKey !== null && $cleanVal !== null) {
                    $extraColumns[$cleanKey] = $cleanVal;
                }
            }
        }

        $createdOn = $this->truncate($this->cleanText($raw['created_on'] ?? null), 60);
        $modifiedOn = $this->truncate($this->cleanText($raw['modified_on'] ?? null), 60);
        $sourceCreatedAt = $this->parseLeadSquaredDateTime($createdOn);
        $sourceModifiedAt = $this->parseLeadSquaredDateTime($modifiedOn)
            ?? $sourceCreatedAt;

        return [
            'prospect_id' => $prospectId,
            'contact_number' => $contactNumber,
            'student_name' => $this->truncate($studentName, 160),
            'father_name' => $this->truncate($this->cleanText($raw['father_name'] ?? $raw['fathers_name'] ?? null), 160),
            'email' => $email,
            'mobile' => $mobile,
            'alternate_mobile' => $alternateMobile,
            'address' => $this->truncate($this->cleanText($raw['address'] ?? null), 255),
            'pincode' => $this->truncate($this->cleanText($raw['pincode'] ?? null), 20),
            'city' => $this->truncate($city, 120),
            'state' => $this->truncate($state, 120),
            'school_name' => $this->truncate($this->cleanText($raw['school_name'] ?? $raw['school'] ?? null), 160),
            'stream' => $this->truncate($this->cleanText($raw['stream'] ?? null), 80),
            'current_class' => $this->truncate($this->cleanText($raw['current_class'] ?? $raw['class'] ?? null), 60),
            'utm_source' => $this->truncate($this->cleanText($raw['utm_source'] ?? null), 120),
            'course' => $this->truncate($this->cleanText($raw['course'] ?? null), 160),
            'contact_stage' => $this->truncate($this->cleanText($raw['contact_stage'] ?? $raw['stage'] ?? null), 120),
            'contact_score' => $this->truncate($this->cleanText($raw['contact_score'] ?? $raw['score'] ?? null), 40),
            'contact_origin' => $this->truncate($this->cleanText($raw['contact_origin'] ?? null), 120),
            'contact_source' => $this->truncate($this->cleanText($raw['contact_source'] ?? null), 120),
            'intent' => $this->truncate($this->cleanText($raw['intent'] ?? null), 80),
            'intent_score' => $this->truncate($this->cleanText($raw['intent_score'] ?? null), 40),
            'call_quality_score' => $this->truncate($this->cleanText($raw['call_quality_score'] ?? null), 40),
            'intent_justification' => $this->truncate($this->cleanText($raw['intent_justification'] ?? null), 1200),
            'objection_concern' => $this->truncate($this->cleanText($raw['objection_concern'] ?? null), 400),
            'scholarship' => $this->truncate($this->cleanText($raw['scholarship'] ?? null), 160),
            'owner' => $this->truncate($this->cleanText($raw['owner'] ?? null), 160),
            'created_on' => $createdOn,
            'modified_on' => $modifiedOn,
            'source_created_at' => $sourceCreatedAt,
            'source_modified_at' => $sourceModifiedAt,
            'source_campaign' => $this->truncate($this->cleanText($raw['source_campaign'] ?? $raw['campaign'] ?? null), 160),
            'page_view' => $this->truncate($this->cleanText($raw['page_view'] ?? null), 120),
            'duplicate_count' => max(
                0,
                (int) ($raw['duplicate_count'] ?? 0),
                isset($raw['duplicate_in_page']) ? max(0, (int) $raw['duplicate_in_page'] - 1) : 0,
            ),
            'duplicate_prospect_ids' => is_array($raw['duplicate_prospect_ids'] ?? null)
                ? array_values(array_unique(array_filter(array_map(fn ($v) => $this->truncate($this->cleanText($v), 191), $raw['duplicate_prospect_ids']))))
                : [],
            'extra_columns' => $extraColumns,
            'recent_notes' => $recentNotes,
        ];
    }

    /**
     * @param  array<string, mixed>  $lead
     * @return array<string, mixed>
     */
    protected function metaPayload(array $lead): array
    {
        return array_filter([
            'prospect_id' => $lead['prospect_id'],
            'contact_number' => $lead['contact_number'],
            'student_name' => $lead['student_name'],
            'stream' => $lead['stream'],
            'current_class' => $lead['current_class'],
            'utm_source' => $lead['utm_source'],
            'course' => $lead['course'],
            'contact_stage' => $lead['contact_stage'],
            'contact_score' => $lead['contact_score'],
            'contact_origin' => $lead['contact_origin'],
            'contact_source' => $lead['contact_source'],
            'intent' => $lead['intent'],
            'intent_score' => $lead['intent_score'],
            'call_quality_score' => $lead['call_quality_score'],
            'intent_justification' => $lead['intent_justification'],
            'objection_concern' => $lead['objection_concern'],
            'scholarship' => $lead['scholarship'],
            'owner' => $lead['owner'],
            'created_on' => $lead['created_on'],
            'modified_on' => $lead['modified_on'],
            'source_campaign' => $lead['source_campaign'],
            'page_view' => $lead['page_view'] ?? null,
            'city' => $lead['city'] ?? null,
            'school_name' => $lead['school_name'] ?? null,
            'duplicate_count' => ($lead['duplicate_count'] ?? 0) > 0 ? $lead['duplicate_count'] : null,
            'duplicate_prospect_ids' => ($lead['duplicate_prospect_ids'] ?? []) !== [] ? $lead['duplicate_prospect_ids'] : null,
            'extra_columns' => ($lead['extra_columns'] ?? []) !== [] ? $lead['extra_columns'] : null,
            'recent_notes' => $lead['recent_notes'] !== [] ? $lead['recent_notes'] : null,
            'last_seen_at' => now()->toIso8601String(),
        ], fn ($value): bool => $value !== null && $value !== '' && $value !== []);
    }

    /**
     * @param  array<string, mixed>  $lead
     * @param  array<string, mixed>  $meta
     * @return array<string, mixed>
     */
    protected function mergeLeadWithMeta(array $lead, array $meta): array
    {
        foreach ($meta as $key => $value) {
            if ($key === 'last_seen_at') {
                continue;
            }

            if (empty($lead[$key]) && ! empty($value)) {
                $lead[$key] = $value;
            }
        }

        return $lead;
    }

    /**
     * @param  array<string, mixed>  $lead
     */
    protected function newLeadSummary(array $lead): string
    {
        return $this->buildSummary('Synced from Central Team.', $lead);
    }

    /**
     * @param  array<string, mixed>  $lead
     */
    protected function duplicateNoteSummary(array $lead, bool $isStudent): string
    {
        $header = $isStudent
            ? 'Already in CRM (Student) and also with Central Team.'
            : 'Already in CRM and also with Central Team.';

        return $this->buildSummary($header, $lead, includeName: true);
    }

    /**
     * @param  array<string, mixed>  $lead
     */
    protected function buildSummary(string $header, array $lead, bool $includeName = false): string
    {
        $lines = [$header];

        if ($includeName && ! $this->isPlaceholderName($lead['student_name'] ?? null)) {
            $lines[] = 'Central Team Name: '.$lead['student_name'];
        }

        $details = $this->detailParts($lead);

        if ($details !== []) {
            $lines[] = implode(' · ', $details);
        }

        $aiParts = [];

        if (filled($lead['intent'] ?? null)) {
            $aiParts[] = 'Intent: '.$lead['intent'];
        }

        if (filled($lead['intent_score'] ?? null)) {
            $aiParts[] = 'Intent Score: '.$lead['intent_score'];
        }

        if (filled($lead['call_quality_score'] ?? null)) {
            $aiParts[] = 'Call Quality: '.$lead['call_quality_score'];
        }

        if ($aiParts !== []) {
            $lines[] = implode(' · ', $aiParts);
        }

        if (filled($lead['intent_justification'] ?? null)) {
            $lines[] = 'Call Summary: '.$lead['intent_justification'];
        }

        if (filled($lead['objection_concern'] ?? null)) {
            $lines[] = 'Objection/Concern: '.$lead['objection_concern'];
        }

        if (! empty($lead['extra_columns']) && is_array($lead['extra_columns'])) {
            $extraBits = [];
            foreach (array_slice($lead['extra_columns'], 0, 10, true) as $k => $v) {
                if (filled($k) && filled($v)) {
                    $extraBits[] = $k.': '.$v;
                }
            }
            if ($extraBits !== []) {
                $lines[] = 'Other Details: '.implode(' · ', $extraBits);
            }
        }

        if (! empty($lead['recent_notes']) && is_array($lead['recent_notes'])) {
            $lines[] = 'Central Team Activity: '.implode(' | ', array_slice($lead['recent_notes'], 0, 4));
        }

        return implode("\n", $lines);
    }

    /**
     * @param  array<string, mixed>  $lead
     * @return list<string>
     */
    protected function detailParts(array $lead): array
    {
        $parts = [];

        if (filled($lead['stream'] ?? null)) {
            $parts[] = 'Stream: '.strtoupper((string) $lead['stream']);
        }

        if (filled($lead['current_class'] ?? null)) {
            $parts[] = 'Class: '.$lead['current_class'];
        }

        if (filled($lead['course'] ?? null)) {
            $parts[] = 'Course: '.$lead['course'];
        }

        if (filled($lead['contact_source'] ?? null)) {
            $parts[] = 'Source: '.$lead['contact_source'];
        } elseif (filled($lead['contact_origin'] ?? null)) {
            $parts[] = 'Origin: '.$lead['contact_origin'];
        }

        if (filled($lead['utm_source'] ?? null)) {
            $parts[] = 'UTM: '.$lead['utm_source'];
        }

        if (filled($lead['contact_stage'] ?? null)) {
            $parts[] = 'Stage: '.$lead['contact_stage'];
        }

        if (filled($lead['contact_score'] ?? null)) {
            $parts[] = 'Score: '.$lead['contact_score'];
        }

        if (filled($lead['source_campaign'] ?? null)) {
            $parts[] = 'Campaign: '.$lead['source_campaign'];
        }

        if (filled($lead['city'] ?? null)) {
            $parts[] = 'City: '.$lead['city'];
        }

        if (filled($lead['owner'] ?? null)) {
            $parts[] = 'Owner: '.$lead['owner'];
        }

        if (filled($lead['page_view'] ?? null)) {
            $parts[] = 'View: '.$lead['page_view'];
        }

        if (filled($lead['modified_on'] ?? null)) {
            $parts[] = 'Modified: '.$lead['modified_on'];
        }

        if (filled($lead['created_on'] ?? null)) {
            $parts[] = 'Created: '.$lead['created_on'];
        }

        if (filled($lead['contact_number'] ?? null)) {
            $parts[] = 'Contact #: '.$lead['contact_number'];
        } elseif (filled($lead['prospect_id'] ?? null)) {
            $parts[] = 'Prospect ID: '.$lead['prospect_id'];
        }

        return $parts;
    }

    protected function resolveCourseId(?string $courseName): int
    {
        if (filled($courseName)) {
            $course = Course::query()
                ->whereRaw('LOWER(name) = ?', [mb_strtolower(trim($courseName))])
                ->where('status', CourseStatus::Active)
                ->orderBy('id')
                ->first();

            if ($course instanceof Course) {
                return $course->id;
            }
        }

        return DefaultCourse::undecided()->id;
    }

    protected function resolveSchoolTagId(?string $rawSchool): ?int
    {
        $clean = $this->cleanText($rawSchool);

        if ($clean === null) {
            return null;
        }

        $display = $this->truncate($clean, 120);

        if ($display === null) {
            return null;
        }

        return LeadTag::query()->firstOrCreate(
            [
                'kind' => LeadTagKind::School->value,
                'name_key' => mb_strtolower($display),
            ],
            [
                'name' => $display,
            ],
        )->id;
    }

    protected function resolveClassTagId(?string $rawClass): ?int
    {
        $display = $this->normalizeClassDisplay($rawClass);

        if ($display === null) {
            return null;
        }

        return LeadTag::query()->firstOrCreate(
            [
                'kind' => LeadTagKind::ClassName->value,
                'name_key' => mb_strtolower($display),
            ],
            [
                'name' => $display,
            ],
        )->id;
    }

    protected function normalizeClassDisplay(?string $raw): ?string
    {
        if (! filled($raw)) {
            return null;
        }

        $value = preg_replace('/\s+/u', ' ', trim((string) $raw)) ?? '';
        $value = trim($value);

        if ($value === '') {
            return null;
        }

        $lower = mb_strtolower($value);
        $lower = preg_replace('/^(class|std|standard|grade)\s+/u', '', $lower) ?? $lower;
        $lower = preg_replace('/^0*(\d{1,2})(?:st|nd|rd|th)$/u', '$1', trim($lower)) ?? $lower;

        if (preg_match('/^0*(\d{1,2})$/', trim($lower), $matches) === 1) {
            $number = (int) $matches[1];

            if ($number >= 1 && $number <= 12) {
                return (string) $number;
            }
        }

        return $value;
    }

    protected function formatPlace(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }

        // Turn "uttar_pradesh" into "Uttar Pradesh"
        $normalized = str_replace('_', ' ', $raw);
        $normalized = preg_replace('/\s+/u', ' ', trim($normalized)) ?? '';

        return $normalized === '' ? null : ucwords(mb_strtolower($normalized));
    }

    /**
     * Deduplicate rows sharing the same 10-digit mobile within a single incoming batch,
     * merging non-empty fields so nothing is lost.
     *
     * @param  list<mixed>  $rows
     * @return list<mixed>
     */
    protected function deduplicateBatchRows(array $rows): array
    {
        $result = [];
        $mobileIndex = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                $result[] = $row;

                continue;
            }

            $mobile = IndianMobileNumber::normalize(
                (string) ($row['phone'] ?? $row['mobile'] ?? $row['student_phone'] ?? '')
            );

            if ($mobile === null) {
                $result[] = $row;

                continue;
            }

            if (! array_key_exists($mobile, $mobileIndex)) {
                $mobileIndex[$mobile] = count($result);
                $result[] = $row;

                continue;
            }

            $existingIdx = $mobileIndex[$mobile];
            $existing = is_array($result[$existingIdx]) ? $result[$existingIdx] : [];

            foreach ($row as $k => $v) {
                if ($k === 'extra_columns' && is_array($v)) {
                    $existing['extra_columns'] = array_merge(
                        is_array($existing['extra_columns'] ?? null) ? $existing['extra_columns'] : [],
                        $v,
                    );

                    continue;
                }

                if ((! isset($existing[$k]) || $this->cleanText($existing[$k]) === null) && $this->cleanText($v) !== null) {
                    $existing[$k] = $v;
                }
            }

            $existing['duplicate_count'] = (int) ($existing['duplicate_count'] ?? 0) + 1;
            $dupIds = is_array($existing['duplicate_prospect_ids'] ?? null) ? $existing['duplicate_prospect_ids'] : [];
            $rowPid = $this->cleanText($row['prospect_id'] ?? null);
            $existingPid = $this->cleanText($existing['prospect_id'] ?? null);
            if ($rowPid !== null && $rowPid !== $existingPid) {
                $dupIds[] = $rowPid;
            }
            if ($dupIds !== []) {
                $existing['duplicate_prospect_ids'] = array_values(array_unique($dupIds));
            }

            $result[$existingIdx] = $existing;
        }

        return $result;
    }

    /**
     * Store compact Central Team sync metadata on an already-enrolled student so they appear cleanly
     * in the "Already Students" tab with their Student ID, even if they were bulk-imported without an enquiry.
     *
     * @param  array<string, mixed>  $meta
     */
    protected function storeCentralTeamMetaOnStudent(Student $student, array $meta, string $prospectKey): void
    {
        try {
            $custom = is_array($student->custom_data) ? $student->custom_data : [];
            $existingCt = is_array($custom['central_team'] ?? null) ? $custom['central_team'] : [];
            $incomingClean = array_filter($meta, fn ($v): bool => $v !== null && $v !== '' && $v !== []);

            $custom['central_team'] = array_merge($existingCt, $incomingClean, [
                'prospect_id' => $prospectKey,
                'matched_at' => now()->toIso8601String(),
            ]);

            $student->forceFill(['custom_data' => $custom])->save();
        } catch (\Throwable) {
            // Never fail sync if student custom_data cannot be saved
        }
    }

    /**
     * Serialize concurrent sync requests for the same mobile number so two browser frames/tabs
     * can never race and create duplicate leads.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    protected function withMobileLock(string $mobile, callable $callback): mixed
    {
        try {
            return Cache::lock('lsq_sync_mobile:'.$mobile, 15)->block(10, $callback);
        } catch (\Throwable) {
            return $callback();
        }
    }

    public function parseLeadSquaredDateTime(?string $raw): ?Carbon
    {
        if (! filled($raw)) {
            return null;
        }

        $value = trim(preg_replace('/\s+/', ' ', (string) $raw) ?? '');

        if ($value === '') {
            return null;
        }

        $tz = config('app.timezone', 'Asia/Kolkata');

        $formats = [
            'd/m/Y h:i A',
            'd/m/Y h:i:s A',
            'd/m/Y H:i:s',
            'd/m/Y H:i',
            'd-m-Y h:i A',
            'd-m-Y h:i:s A',
            'd-m-Y H:i:s',
            'd-m-Y H:i',
            'Y-m-d H:i:s',
            'Y-m-d H:i',
            'd M Y h:i A',
            'd M Y, h:i A',
            'd/m/Y',
            'Y-m-d',
        ];

        foreach ($formats as $format) {
            try {
                $dt = Carbon::createFromFormat($format, $value, $tz);

                if ($dt !== false && $dt->year >= 2015 && $dt->year <= 2035) {
                    return $dt;
                }
            } catch (\Throwable) {
                // try next format
            }
        }

        try {
            $dt = Carbon::parse($value, $tz);

            if ($dt->year >= 2015 && $dt->year <= 2035) {
                return $dt;
            }
        } catch (\Throwable) {
            return null;
        }

        return null;
    }

    protected function cleanText(mixed $value): ?string
    {
        if ($value === null || is_array($value) || is_bool($value)) {
            return null;
        }

        $text = preg_replace('/\s+/u', ' ', trim((string) $value)) ?? '';
        $text = trim($text);

        if ($text === '' || in_array(mb_strtolower($text), ['-', '--', '—', 'n/a', 'na', 'null', 'none'], true)) {
            return null;
        }

        return $text;
    }

    protected function truncate(?string $value, int $max): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return mb_substr($value, 0, $max);
    }
}
