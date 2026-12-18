<?php

namespace App\Services;

use App\Enums\LeadSource;
use App\Enums\StudentStatus;
use App\Enums\VisitStatus;
use App\Models\Enquiry;
use App\Models\LeadSquaredSyncRun;
use App\Models\Student;
use App\Models\Visit;
use App\Support\CrmCacheInvalidator;
use App\Support\IndianMobileNumber;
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
        $rows = array_slice($rows, 0, self::MAX_BATCH_SIZE);

        $created = 0;
        $existingNoted = 0;
        $alreadySynced = 0;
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
                'already_synced' => $alreadySynced++,
                'enrolled_noted' => $enrolledNoted++,
                default => $invalid++,
            };

            if (in_array($result['status'], ['created', 'existing_noted', 'enrolled_noted'], true)) {
                $changedAny = true;
            }

            if (count($samples) < 25) {
                $samples[] = [
                    'status' => $result['status'],
                    'name' => $result['name'],
                    'mobile' => $result['mobile'],
                    'enquiry_number' => $result['enquiry_number'],
                    'reason' => $result['reason'],
                ];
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
            'already_synced_count' => $alreadySynced,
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
            'enrolled_noted' => $enrolledNoted,
            'invalid' => $invalid,
            'samples' => $samples,
        ];
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array{
     *     status: 'created'|'existing_noted'|'already_synced'|'enrolled_noted'|'invalid',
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
        $prospectKey = $lead['prospect_id'] ?? ('mobile:'.$mobile);
        $meta = $this->metaPayload($lead);

        if ($lead['prospect_id'] !== null) {
            $byProspect = Enquiry::query()
                ->where('leadsquared_prospect_id', $lead['prospect_id'])
                ->first();

            if ($byProspect instanceof Enquiry) {
                $this->refreshMeta($byProspect, $meta);

                return [
                    'status' => 'already_synced',
                    'name' => $lead['student_name'],
                    'mobile' => $mobile,
                    'enquiry_number' => $byProspect->enquiry_number,
                    'reason' => 'Already synced from LeadSquared.',
                ];
            }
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
        ])->save();

        return [
            'status' => 'created',
            'name' => $lead['student_name'],
            'mobile' => $mobile,
            'enquiry_number' => $enquiry->enquiry_number,
            'reason' => 'Created as unassigned LeadSquared lead.',
        ];
    }

    /**
     * @param  array<string, ?string>  $lead
     * @param  array<string, mixed>  $meta
     * @return array{
     *     status: 'created'|'existing_noted'|'already_synced'|'enrolled_noted'|'invalid',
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
            $alreadyNoted = $student->visits()
                ->where('remarks', 'like', Visit::LEADSQUARED_SYNC_REMARKS_PREFIX.'%')
                ->exists();

            if ($alreadyNoted) {
                return [
                    'status' => 'already_synced',
                    'name' => $student->name,
                    'mobile' => $mobile,
                    'enquiry_number' => $existingEnquiry?->enquiry_number,
                    'reason' => 'Student already linked with LeadSquared.',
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
                    ])->save();
                }

                return [
                    'status' => 'enrolled_noted',
                    'name' => $student->name,
                    'mobile' => $mobile,
                    'enquiry_number' => $existingEnquiry?->enquiry_number,
                    'reason' => 'Already a student in CRM — added CRM + LeadSquared note.',
                ];
            }

            return [
                'status' => 'already_synced',
                'name' => $student->name,
                'mobile' => $mobile,
                'enquiry_number' => $existingEnquiry?->enquiry_number,
                'reason' => 'Already an archived/inactive student in CRM.',
            ];
        }

        if ($existingEnquiry instanceof Enquiry) {
            $alreadyLinked = $existingEnquiry->lead_source === LeadSource::LeadSquared
                || filled($existingEnquiry->leadsquared_prospect_id)
                || $existingEnquiry->visits()
                    ->where('remarks', 'like', Visit::LEADSQUARED_SYNC_REMARKS_PREFIX.'%')
                    ->exists();

            if ($alreadyLinked) {
                $this->refreshMeta($existingEnquiry, $meta);

                return [
                    'status' => 'already_synced',
                    'name' => $student->name,
                    'mobile' => $mobile,
                    'enquiry_number' => $existingEnquiry->enquiry_number,
                    'reason' => 'Already in CRM and linked to LeadSquared.',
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

            $existingEnquiry->forceFill([
                'leadsquared_prospect_id' => $prospectKey,
                'leadsquared_meta' => $meta,
            ])->save();

            return [
                'status' => 'existing_noted',
                'name' => $student->name,
                'mobile' => $mobile,
                'enquiry_number' => $existingEnquiry->enquiry_number,
                'reason' => 'Already in CRM — added note that lead is on CRM & LeadSquared.',
            ];
        }

        // Student exists without any enquiry and is not enrolled/protected: create an unassigned enquiry.
        $this->backfillMissingStudentFields($student, $lead);

        $enquiry = $this->enquiries->create([
            'name' => $student->name ?: $lead['student_name'],
            'father_name' => $student->father_name ?: $lead['father_name'],
            'email' => $student->email ?: $lead['email'],
            'mobile' => $mobile,
            'meeting_with_user_id' => null,
            'visit_status' => VisitStatus::Interested->value,
            'discussion_summary' => $this->newLeadSummary($lead),
            'remarks' => Visit::LEADSQUARED_SYNC_REMARKS_PREFIX.$prospectKey,
        ], null, LeadSource::LeadSquared);

        $enquiry->forceFill([
            'leadsquared_prospect_id' => $prospectKey,
            'leadsquared_meta' => $meta,
        ])->save();

        return [
            'status' => 'created',
            'name' => $student->name,
            'mobile' => $mobile,
            'enquiry_number' => $enquiry->enquiry_number,
            'reason' => 'Created as unassigned LeadSquared lead.',
        ];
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
     * @param  array<string, ?string>  $lead
     */
    protected function backfillMissingStudentFields(Student $student, array $lead): void
    {
        if (! $this->recordGuard->allows($student)) {
            return;
        }

        $updates = [];

        if (blank($student->email) && filled($lead['email'])) {
            $updates['email'] = $lead['email'];
        }

        if (blank($student->father_name) && filled($lead['father_name'])) {
            $updates['father_name'] = $lead['father_name'];
        }

        if ($updates !== []) {
            $student->update($updates);
        }
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    protected function refreshMeta(Enquiry $enquiry, array $meta): void
    {
        $existing = is_array($enquiry->leadsquared_meta) ? $enquiry->leadsquared_meta : [];
        $merged = array_merge($existing, array_filter($meta, fn ($v): bool => $v !== null && $v !== ''));
        $merged['last_seen_at'] = now()->toIso8601String();

        $enquiry->forceFill(['leadsquared_meta' => $merged])->save();
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, ?string>
     */
    protected function normalizeRow(array $raw): array
    {
        $mobile = IndianMobileNumber::normalize(
            (string) ($raw['phone'] ?? $raw['mobile'] ?? $raw['student_phone'] ?? '')
        );

        $studentName = $this->cleanText($raw['student_name'] ?? $raw['name'] ?? null);

        if ($studentName === null) {
            $studentName = 'LeadSquared Lead';
        }

        $emailRaw = $this->cleanText($raw['email'] ?? $raw['students_email'] ?? null);
        $email = $emailRaw !== null && filter_var($emailRaw, FILTER_VALIDATE_EMAIL)
            ? mb_strtolower($emailRaw)
            : null;

        return [
            'prospect_id' => $this->truncate($this->cleanText($raw['prospect_id'] ?? null), 191),
            'student_name' => $this->truncate($studentName, 160),
            'father_name' => $this->truncate($this->cleanText($raw['father_name'] ?? $raw['fathers_name'] ?? null), 160),
            'email' => $email,
            'mobile' => $mobile,
            'contact_stage' => $this->truncate($this->cleanText($raw['contact_stage'] ?? $raw['stage'] ?? null), 120),
            'contact_score' => $this->truncate($this->cleanText($raw['contact_score'] ?? $raw['score'] ?? null), 40),
            'owner' => $this->truncate($this->cleanText($raw['owner'] ?? null), 160),
            'created_on' => $this->truncate($this->cleanText($raw['created_on'] ?? null), 60),
            'source_campaign' => $this->truncate($this->cleanText($raw['source_campaign'] ?? $raw['campaign'] ?? null), 160),
        ];
    }

    /**
     * @param  array<string, ?string>  $lead
     * @return array<string, mixed>
     */
    protected function metaPayload(array $lead): array
    {
        return array_filter([
            'prospect_id' => $lead['prospect_id'],
            'student_name' => $lead['student_name'],
            'contact_stage' => $lead['contact_stage'],
            'contact_score' => $lead['contact_score'],
            'owner' => $lead['owner'],
            'created_on' => $lead['created_on'],
            'source_campaign' => $lead['source_campaign'],
            'last_seen_at' => now()->toIso8601String(),
        ], fn ($value): bool => $value !== null && $value !== '');
    }

    /**
     * @param  array<string, ?string>  $lead
     */
    protected function newLeadSummary(array $lead): string
    {
        $lines = ['Synced from LeadSquared.'];
        $details = $this->detailParts($lead);

        if ($details !== []) {
            $lines[] = implode(' · ', $details);
        }

        return implode("\n", $lines);
    }

    /**
     * @param  array<string, ?string>  $lead
     */
    protected function duplicateNoteSummary(array $lead, bool $isStudent): string
    {
        $header = $isStudent
            ? 'Already in CRM (Student) and also on LeadSquared.'
            : 'Already in CRM and also on LeadSquared.';

        $lines = [$header];

        if (filled($lead['student_name']) && $lead['student_name'] !== 'LeadSquared Lead') {
            $lines[] = 'LeadSquared Name: '.$lead['student_name'];
        }

        $details = $this->detailParts($lead);

        if ($details !== []) {
            $lines[] = implode(' · ', $details);
        }

        return implode("\n", $lines);
    }

    /**
     * @param  array<string, ?string>  $lead
     * @return list<string>
     */
    protected function detailParts(array $lead): array
    {
        $parts = [];

        if (filled($lead['contact_stage'])) {
            $parts[] = 'Stage: '.$lead['contact_stage'];
        }

        if (filled($lead['contact_score'])) {
            $parts[] = 'Score: '.$lead['contact_score'];
        }

        if (filled($lead['source_campaign'])) {
            $parts[] = 'Campaign: '.$lead['source_campaign'];
        }

        if (filled($lead['owner'])) {
            $parts[] = 'Owner: '.$lead['owner'];
        }

        if (filled($lead['created_on'])) {
            $parts[] = 'LeadSquared Created: '.$lead['created_on'];
        }

        if (filled($lead['prospect_id'])) {
            $parts[] = 'Prospect ID: '.$lead['prospect_id'];
        }

        return $parts;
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
