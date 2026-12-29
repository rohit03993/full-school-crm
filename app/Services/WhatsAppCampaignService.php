<?php

namespace App\Services;

use App\Enums\EnrollmentStatus;
use App\Enums\LeadSource;
use App\Enums\StudentStatus;
use App\Enums\VisitStatus;
use App\Enums\WhatsAppAudienceType;
use App\Enums\WhatsAppCampaignStatus;
use App\Enums\WhatsAppRecipientStatus;
use App\Filament\Resources\Enquiries\EnquiryResource;
use App\Jobs\RunWhatsAppCampaignJob;
use App\Models\Enquiry;
use App\Models\MetaWhatsAppMessage;
use App\Models\Student;
use App\Models\User;
use App\Models\WhatsAppCampaign;
use App\Models\WhatsAppCampaignRecipient;
use App\Models\WhatsAppTemplate;
use App\Services\WhatsAppDispatchService;
use App\Support\BulkSendGuard;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class WhatsAppCampaignService
{
    public function __construct(
        protected WhatsAppTemplateParamResolver $paramResolver,
    ) {}

    /**
     * @param  array{
     *     name: string,
     *     whatsapp_template_id: int,
     *     audience_type?: string,
     *     course_id?: int|null,
     *     batch_id?: int|null,
     *     academic_session_id?: int|null,
     *     visit_status_filter?: string|null,
     *     campaign_variables?: array<string, string|null>|null,
     *     student_ids?: list<int>|null
     * }  $data
     */
    public function createCampaign(array $data, User $creator): WhatsAppCampaign
    {
        $template = WhatsAppTemplate::query()->findOrFail($data['whatsapp_template_id']);
        $audienceType = WhatsAppAudienceType::tryFrom((string) ($data['audience_type'] ?? ''))
            ?? WhatsAppAudienceType::Batch;
        $studentsQuery = $this->audienceStudentsQuery($data, $audienceType);
        $totalRecipients = $studentsQuery ? (int) (clone $studentsQuery)->count('students.id') : 0;
        $data['campaign_variables'] = $this->withLeadAudienceVariables($data, $audienceType);

        $campaign = WhatsAppCampaign::query()->create([
            'whatsapp_template_id' => $template->id,
            'course_id' => $data['course_id'] ?? null,
            'audience_type' => $audienceType,
            'batch_id' => $data['batch_id'] ?? null,
            'academic_session_id' => $data['academic_session_id'] ?? null,
            'name' => $data['name'],
            'status' => WhatsAppCampaignStatus::Draft,
            'visit_status_filter' => $data['visit_status_filter'] ?? null,
            'campaign_variables' => $this->normalizeCampaignVariables($data['campaign_variables'] ?? null),
            'total_recipients' => $totalRecipients,
            'created_by' => $creator->id,
        ]);

        if ($studentsQuery !== null) {
            (clone $studentsQuery)
                ->select(['students.id', 'students.mobile'])
                ->chunkById(500, function (Collection $chunk) use ($campaign): void {
                    $now = now();
                    $rows = $chunk->map(fn (Student $student): array => [
                        'whatsapp_campaign_id' => $campaign->id,
                        'student_id' => $student->id,
                        'phone' => (string) $student->mobile,
                        'status' => WhatsAppRecipientStatus::Pending->value,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ])->all();

                    if ($rows !== []) {
                        WhatsAppCampaignRecipient::query()->insert($rows);
                    }
                }, 'students.id', 'id');
        }

        return $campaign->loadCount(['recipients']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function estimateAudienceCount(array $data): int
    {
        $audienceType = WhatsAppAudienceType::tryFrom((string) ($data['audience_type'] ?? ''))
            ?? WhatsAppAudienceType::Batch;

        if ($audienceType === WhatsAppAudienceType::Leads && empty($data['student_ids'])) {
            return (int) $this->leadAudienceBaseQuery($data)
                ->whereHas('student', function (Builder $student): void {
                    $student->where('status', '!=', StudentStatus::Dropped->value)
                        ->whereNotNull('mobile')
                        ->where('mobile', '!=', '')
                        ->where('is_call_blocked', false);
                })
                ->distinct('student_id')
                ->count('student_id');
        }

        $query = $this->audienceStudentsQuery($data, $audienceType);

        return $query ? (int) $query->count('students.id') : 0;
    }

    public function queueCampaign(WhatsAppCampaign $campaign, User $sender, bool $wait = true): WhatsAppCampaign
    {
        $guard = app(BulkSendGuard::class);
        $lockKey = 'whatsapp-campaign:'.$campaign->id;

        if (! $guard->acquire($lockKey)) {
            throw new \RuntimeException('This campaign is already being sent. Please wait.');
        }

        try {
            $campaign->refresh();

            if (in_array($campaign->status, [
                WhatsAppCampaignStatus::Queued,
                WhatsAppCampaignStatus::Running,
            ], true)) {
                throw new \RuntimeException('This campaign is already being sent. Please wait.');
            }

            $dispatch = app(WhatsAppDispatchService::class);

            if (! $dispatch->isConfigured()) {
                throw new \RuntimeException($dispatch->configurationError());
            }

            $this->assertHeaderFilePresent($campaign);

            $justCreatedDraft = $campaign->status === WhatsAppCampaignStatus::Draft
                && $campaign->created_at !== null
                && $campaign->created_at->gt(now()->subSeconds(10))
                && $campaign->recipients()->exists();

            if (! $justCreatedDraft) {
                $this->refreshCampaignRecipients($campaign);
                $campaign->refresh();
            }

            if ((int) $campaign->total_recipients < 1) {
                throw new \RuntimeException('No recipients with mobile numbers for this campaign.');
            }

            $campaign->update([
                'status' => WhatsAppCampaignStatus::Queued,
                'shot_by' => $sender->id,
                'shot_at' => now(),
            ]);

            if ($wait) {
                $this->runCampaignNow($campaign);
            } else {
                RunWhatsAppCampaignJob::dispatch($campaign->id);
            }

            return $campaign->fresh();
        } finally {
            $guard->release($lockKey);
        }
    }

    protected function runCampaignNow(WhatsAppCampaign $campaign): void
    {
        $inlineLimit = (int) config('whatsapp.inline_campaign_recipient_limit', 50);
        $total = (int) $campaign->total_recipients;
        $batchSize = max(1, min(50, (int) config('whatsapp.batch_size', 10)));
        $maxRuns = max(1, (int) ceil($total / $batchSize)) + 2;

        if ($total > $inlineLimit) {
            RunWhatsAppCampaignJob::dispatch($campaign->id);

            return;
        }

        $runs = 0;

        while ($runs < $maxRuns) {
            RunWhatsAppCampaignJob::dispatchSync($campaign->id);
            $campaign->refresh();

            if ($campaign->status === WhatsAppCampaignStatus::Completed) {
                return;
            }

            $pending = $campaign->recipients()
                ->whereIn('status', [
                    WhatsAppRecipientStatus::Pending,
                    WhatsAppRecipientStatus::Processing,
                ])
                ->exists();

            if (! $pending) {
                return;
            }

            $runs++;
        }
    }

    public function sendSingle(Student $student, WhatsAppTemplate $template, User $sender, array $manualParams = [], bool $wait = true, ?array $headerMedia = null): WhatsAppCampaignRecipient
    {
        $dispatch = app(WhatsAppDispatchService::class);

        if (! $dispatch->isConfigured()) {
            throw new \RuntimeException($dispatch->configurationError());
        }

        $campaignVariables = [];

        if ($manualParams !== []) {
            $campaignVariables['_manual'] = collect($manualParams)
                ->filter(fn (mixed $value): bool => filled($value))
                ->all();
        }

        if (is_array($headerMedia) && filled($headerMedia['id'] ?? null)) {
            $campaignVariables['_header'] = [
                'type' => strtolower((string) ($headerMedia['type'] ?? 'image')),
                'id' => (string) $headerMedia['id'],
                'path' => $headerMedia['path'] ?? null,
                'mime' => $headerMedia['mime'] ?? null,
                'filename' => $headerMedia['filename'] ?? null,
            ];
        }

        if ($campaignVariables === []) {
            $campaignVariables = null;
        }

        $campaign = WhatsAppCampaign::query()->create([
            'whatsapp_template_id' => $template->id,
            'name' => $template->name.' · '.$student->name,
            'status' => WhatsAppCampaignStatus::Queued,
            'total_recipients' => 1,
            'campaign_variables' => $campaignVariables,
            'created_by' => $sender->id,
            'shot_by' => $sender->id,
            'shot_at' => now(),
        ]);

        $recipient = WhatsAppCampaignRecipient::query()->create([
            'whatsapp_campaign_id' => $campaign->id,
            'student_id' => $student->id,
            'phone' => (string) $student->mobile,
            'status' => WhatsAppRecipientStatus::Pending,
        ]);

        if ($wait) {
            $this->runCampaignNow($campaign);
        } else {
            RunWhatsAppCampaignJob::dispatch($campaign->id);
        }

        return $recipient->fresh() ?? $recipient;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return Builder<Student>|null
     */
    protected function audienceStudentsQuery(array $data, WhatsAppAudienceType $audienceType): ?Builder
    {
        if (! empty($data['student_ids'])) {
            return $this->exceptDropped(Student::query())
                ->whereIn('id', $data['student_ids'])
                ->whereNotNull('mobile')
                ->where('mobile', '!=', '');
        }

        return match ($audienceType) {
            WhatsAppAudienceType::Batch => $this->batchAudienceStudentsQuery($data),
            WhatsAppAudienceType::Course => $this->courseAudienceStudentsQuery($data),
            WhatsAppAudienceType::Leads => $this->leadAudienceStudentsQuery($data),
        };
    }

    /**
     * @param  array<string, mixed>  $data
     * @return Collection<int, Student>
     */
    protected function audienceStudents(array $data, WhatsAppAudienceType $audienceType): Collection
    {
        $query = $this->audienceStudentsQuery($data, $audienceType);

        return $query ? $query->get() : collect();
    }

    /**
     * @return list<int>
     */
    public static function idList(mixed $value): array
    {
        if (! is_array($value)) {
            $value = filled($value) ? [$value] : [];
        }

        $ids = [];

        foreach ($value as $id) {
            if (is_numeric($id) && (int) $id > 0) {
                $ids[] = (int) $id;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<int>
     */
    protected function courseIds(array $data): array
    {
        if (array_key_exists('course_ids', $data)) {
            return self::idList($data['course_ids']);
        }

        return filled($data['course_id'] ?? null) ? [(int) $data['course_id']] : [];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<int>
     */
    protected function batchIds(array $data): array
    {
        if (array_key_exists('batch_ids', $data)) {
            return self::idList($data['batch_ids']);
        }

        return filled($data['batch_id'] ?? null) ? [(int) $data['batch_id']] : [];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return Builder<Student>|null
     */
    protected function batchAudienceStudentsQuery(array $data): ?Builder
    {
        $batchIds = $this->batchIds($data);

        if ($batchIds === []) {
            return null;
        }

        return $this->exceptDropped(Student::query())
            ->whereNotNull('mobile')
            ->where('mobile', '!=', '')
            ->whereHas('batchStudents', function (Builder $batchStudentQuery) use ($batchIds): void {
                $batchStudentQuery
                    ->where('is_active', true)
                    ->whereIn('batch_id', $batchIds);
            });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return Builder<Student>|null
     */
    protected function courseAudienceStudentsQuery(array $data): ?Builder
    {
        $courseIds = $this->courseIds($data);

        if ($courseIds === []) {
            return null;
        }

        return $this->exceptDropped(Student::query())
            ->whereNotNull('mobile')
            ->where('mobile', '!=', '')
            ->whereHas('enrollments', function (Builder $enrollmentQuery) use ($data, $courseIds): void {
                $enrollmentQuery
                    ->where('is_active', true)
                    ->where('status', EnrollmentStatus::Enrolled)
                    ->whereIn('course_id', $courseIds);

                if (! empty($data['academic_session_id'])) {
                    $enrollmentQuery->where('academic_session_id', $data['academic_session_id']);
                }
            });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return Builder<Student>|null
     */
    protected function leadAudienceStudentsQuery(array $data): ?Builder
    {
        $baseQuery = $this->leadAudienceBaseQuery($data);

        return $this->exceptDropped(Student::query())
            ->whereIn('id', $baseQuery->select('student_id')->whereNotNull('student_id'))
            ->whereNotNull('mobile')
            ->where('mobile', '!=', '')
            ->where('is_call_blocked', false);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return Builder<Enquiry>
     */
    protected function leadAudienceBaseQuery(array $data): Builder
    {
        $query = Enquiry::query()->openPipelineLeads();
        $scope = (string) ($data['lead_scope'] ?? '');

        if (! empty($data['assigned_staff_id'])) {
            $query->where('meeting_with_user_id', (int) $data['assigned_staff_id'])
                ->whereNotNull('calling_assigned_at');
        }

        $schoolIds = self::idList($data['lead_school_tag_id'] ?? null);

        if ($schoolIds !== []) {
            $query->whereIn('lead_school_tag_id', $schoolIds);
        }

        $rawClass = $data['lead_class'] ?? null;
        $classes = array_values(array_filter(array_map(
            fn (mixed $v): string => trim((string) $v),
            is_array($rawClass) ? $rawClass : (filled($rawClass) ? [$rawClass] : []),
        )));

        if ($classes !== []) {
            $query->where(function (Builder $inner) use ($classes): void {
                foreach ($classes as $classValue) {
                    $inner->orWhere(function (Builder $sub) use ($classValue): void {
                        EnquiryResource::constrainToClass($sub, $classValue);
                    });
                }
            });
        }

        if (filled($data['lead_source'] ?? null)) {
            $sourceVal = (string) $data['lead_source'];
            if ($sourceVal === LeadSource::LeadSquared->value) {
                $query->where(function (Builder $inner) use ($sourceVal): void {
                    $inner->where('lead_source', $sourceVal)
                        ->orWhereNotNull('leadsquared_prospect_id');
                });
            } else {
                $query->where('lead_source', $sourceVal);
            }
        }

        $rawExcelSources = $data['lead_excel_source'] ?? null;
        $excelSources = array_values(array_filter(array_map(
            fn (mixed $v): string => trim((string) $v),
            is_array($rawExcelSources) ? $rawExcelSources : (filled($rawExcelSources) ? [$rawExcelSources] : []),
        )));

        if ($excelSources !== []) {
            $query->whereIn('excel_source_name', $excelSources);
        }

        if (filled($data['lead_stream'] ?? null)) {
            EnquiryResource::whereJsonFieldEquals($query, 'stream', (string) $data['lead_stream']);
        }

        if (filled($data['lead_city'] ?? null)) {
            $city = mb_strtolower(trim((string) $data['lead_city']));
            $query->whereHas(
                'student',
                fn (Builder $student): Builder => $student->whereRaw('LOWER(city) = ?', [$city]),
            );
        }

        if (filled($data['lead_visit_status'] ?? null)) {
            $statusVal = (string) $data['lead_visit_status'];
            if ($statusVal === VisitStatus::NotCalled->value) {
                $query->where(function (Builder $inner) use ($statusVal): void {
                    $inner->whereNull('latest_visit_status')
                        ->orWhere('latest_visit_status', $statusVal);
                });
            } else {
                $query->where('latest_visit_status', $statusVal);
            }
        }

        $enquiryIds = self::idList($data['enquiry_ids'] ?? []);

        if ($scope === 'selected') {
            if ($enquiryIds === []) {
                return $query->whereRaw('0 = 1');
            }

            $query->whereIn('id', $enquiryIds);
        } elseif ($enquiryIds !== []) {
            $query->whereIn('id', $enquiryIds);
        }

        $mobiles = $this->leadMobiles($data['lead_mobiles'] ?? null);

        if ($scope === 'numbers') {
            if ($mobiles === []) {
                return $query->whereRaw('0 = 1');
            }

            $query->whereHas('student', function (Builder $student) use ($mobiles): void {
                $student->where(function (Builder $mobileQuery) use ($mobiles): void {
                    foreach ($mobiles as $mobile) {
                        $mobileQuery->orWhere('mobile', 'like', '%'.$mobile);
                    }
                });
            });
        } elseif ($mobiles !== []) {
            $query->whereHas('student', function (Builder $student) use ($mobiles): void {
                $student->where(function (Builder $mobileQuery) use ($mobiles): void {
                    foreach ($mobiles as $mobile) {
                        $mobileQuery->orWhere('mobile', 'like', '%'.$mobile);
                    }
                });
            });
        }

        return $query;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>|null
     */
    protected function withLeadAudienceVariables(array $data, WhatsAppAudienceType $audienceType): ?array
    {
        $variables = is_array($data['campaign_variables'] ?? null) ? $data['campaign_variables'] : [];

        if ($audienceType !== WhatsAppAudienceType::Leads) {
            return $variables === [] ? null : $variables;
        }

        $variables['audience_source'] = 'leads';
        $variables['_lead_scope'] = filled($data['lead_scope'] ?? null) ? (string) $data['lead_scope'] : null;
        $schoolIds = self::idList($data['lead_school_tag_id'] ?? null);
        $variables['_lead_school_tag_id'] = $schoolIds === [] ? null : $schoolIds;

        $rawClass = $data['lead_class'] ?? null;
        $classes = array_values(array_filter(array_map(
            fn (mixed $v): string => trim((string) $v),
            is_array($rawClass) ? $rawClass : (filled($rawClass) ? [$rawClass] : []),
        )));
        $variables['_lead_class'] = $classes === [] ? null : $classes;
        $variables['_lead_source'] = filled($data['lead_source'] ?? null) ? (string) $data['lead_source'] : null;
        $rawExcelSources = $data['lead_excel_source'] ?? null;
        $excelSources = array_values(array_filter(array_map(
            fn (mixed $v): string => trim((string) $v),
            is_array($rawExcelSources) ? $rawExcelSources : (filled($rawExcelSources) ? [$rawExcelSources] : []),
        )));
        $variables['_lead_excel_source'] = $excelSources === [] ? null : $excelSources;
        $variables['_lead_stream'] = filled($data['lead_stream'] ?? null) ? (string) $data['lead_stream'] : null;
        $variables['_lead_city'] = filled($data['lead_city'] ?? null) ? (string) $data['lead_city'] : null;
        $variables['_lead_visit_status'] = filled($data['lead_visit_status'] ?? null) ? (string) $data['lead_visit_status'] : null;
        $variables['_enquiry_ids'] = self::idList($data['enquiry_ids'] ?? []);
        $variables['_lead_mobiles'] = $this->leadMobiles($data['lead_mobiles'] ?? null);
        $variables['_assigned_staff_id'] = filled($data['assigned_staff_id'] ?? null) ? (int) $data['assigned_staff_id'] : null;

        return $variables;
    }

    /**
     * @return list<string>
     */
    public function leadMobiles(mixed $value): array
    {
        if (is_string($value)) {
            $value = preg_split('/[\s,;]+/', $value) ?: [];
        }

        if (! is_array($value)) {
            return [];
        }

        $mobiles = [];

        foreach ($value as $item) {
            $digits = preg_replace('/\D+/', '', (string) $item) ?? '';

            if (strlen($digits) >= 10) {
                $mobiles[] = substr($digits, -10);
            }
        }

        return array_values(array_unique($mobiles));
    }

    /**
     * @return array<string, mixed>
     */
    public function leadAudienceDataFromCampaign(WhatsAppCampaign $campaign): array
    {
        return [
            'audience_type' => WhatsAppAudienceType::Leads->value,
            'lead_scope' => $campaign->campaignVariable('_lead_scope', null),
            'lead_school_tag_id' => $campaign->campaignVariable('_lead_school_tag_id', null),
            'lead_class' => $campaign->campaignVariable('_lead_class', null),
            'lead_source' => $campaign->campaignVariable('_lead_source', null),
            'lead_excel_source' => $campaign->campaignVariable('_lead_excel_source', null),
            'lead_stream' => $campaign->campaignVariable('_lead_stream', null),
            'lead_city' => $campaign->campaignVariable('_lead_city', null),
            'lead_visit_status' => $campaign->campaignVariable('_lead_visit_status', null),
            'enquiry_ids' => $campaign->campaignVariable('_enquiry_ids', []),
            'lead_mobiles' => $campaign->campaignVariable('_lead_mobiles', []),
            'assigned_staff_id' => $campaign->campaignVariable('_assigned_staff_id', null),
        ];
    }

    public function refreshCampaignRecipients(WhatsAppCampaign $campaign): void
    {
        if ($campaign->status !== WhatsAppCampaignStatus::Draft) {
            return;
        }

        if ($campaign->campaignVariable('audience_source') === 'activity_marks') {
            $this->refreshActivityMarksRecipients($campaign);

            return;
        }

        if (in_array($campaign->campaignVariable('audience_source'), ['attendance', 'punch_manual', 'punch_biometric'], true)) {
            $this->refreshAttendanceRecipients($campaign);

            return;
        }

        $storedStudentIds = $campaign->campaignVariable('_student_ids');

        if (is_array($storedStudentIds) && $storedStudentIds !== []) {
            $students = $this->exceptDropped(Student::query())
                ->whereIn('id', $storedStudentIds)
                ->whereNotNull('mobile')
                ->where('mobile', '!=', '')
                ->get();

            $this->replaceCampaignRecipients($campaign, $students);

            return;
        }

        if ($campaign->audience_type === WhatsAppAudienceType::Leads || $campaign->campaignVariable('audience_source') === 'leads') {
            $students = $this->audienceStudents($this->leadAudienceDataFromCampaign($campaign), WhatsAppAudienceType::Leads);
            $this->replaceCampaignRecipients($campaign, $students);

            return;
        }

        $data = [
            'course_id' => $campaign->course_id,
            'batch_id' => $campaign->batch_id,
            'academic_session_id' => $campaign->academic_session_id,
            'visit_status_filter' => $campaign->visit_status_filter,
        ];

        $storedCourseIds = $campaign->campaignVariable('_audience_course_ids', null);
        $storedBatchIds = $campaign->campaignVariable('_audience_batch_ids', null);

        if (is_array($storedCourseIds)) {
            $data['course_ids'] = $storedCourseIds;
        }

        if (is_array($storedBatchIds)) {
            $data['batch_ids'] = $storedBatchIds;
        }

        $students = $this->audienceStudents($data, $campaign->audience_type);

        $this->replaceCampaignRecipients($campaign, $students);
    }

    protected function refreshActivityMarksRecipients(WhatsAppCampaign $campaign): void
    {
        $testKey = (string) $campaign->campaignVariable('test_key');

        if ($testKey === '') {
            return;
        }

        $marksService = app(ActivityMarksWhatsAppService::class);
        $summaries = $marksService->buildStudentMarksSummaries($testKey);
        $students = $marksService->studentsWithMarks($testKey);
        $onlyStudentId = (int) $campaign->campaignVariable('only_student_id');

        if ($onlyStudentId > 0) {
            $summaries = array_key_exists($onlyStudentId, $summaries)
                ? [$onlyStudentId => $summaries[$onlyStudentId]]
                : [];
            $students = $students->where('id', $onlyStudentId)->values();
        }

        $campaign->update([
            'campaign_variables' => array_merge($campaign->campaign_variables ?? [], [
                '_student_ids' => $students->pluck('id')->all(),
                '_student_marks' => $summaries,
                '_student_rolls' => $students->load('activeEnrollment')
                    ->mapWithKeys(fn (Student $student): array => [
                        $student->id => (string) ($student->activeEnrollment?->enrollment_number ?? ''),
                    ])
                    ->filter(fn (string $roll): bool => $roll !== '')
                    ->all(),
            ]),
            'total_recipients' => $students->count(),
        ]);

        $this->replaceCampaignRecipients($campaign, $students);
    }

    protected function refreshAttendanceRecipients(WhatsAppCampaign $campaign): void
    {
        $storedStudentIds = $campaign->campaignVariable('_student_ids');

        if (! is_array($storedStudentIds) || $storedStudentIds === []) {
            return;
        }

        $students = $this->exceptDropped(Student::query())
            ->whereIn('id', $storedStudentIds)
            ->whereNotNull('mobile')
            ->where('mobile', '!=', '')
            ->get();

        $statusByStudent = $campaign->campaignVariable('_student_attendance_status', []);

        if (! is_array($statusByStudent)) {
            $statusByStudent = [];
        }

        $eligibleStatuses = $students->mapWithKeys(
            fn (Student $student): array => [$student->id => (string) ($statusByStudent[$student->id] ?? '')]
        )->all();

        $campaign->update([
            'campaign_variables' => array_merge($campaign->campaign_variables ?? [], [
                '_student_ids' => $students->pluck('id')->all(),
                '_student_attendance_status' => $eligibleStatuses,
            ]),
            'total_recipients' => $students->count(),
        ]);

        $this->replaceCampaignRecipients($campaign, $students);
    }

    /**
     * A dropped student keeps an active admission so old fees stay. Campaigns must still skip them.
     */
    protected function exceptDropped(Builder $query): Builder
    {
        return $query->where('status', '!=', StudentStatus::Dropped->value);
    }

    /**
     * @param  Collection<int, Student>  $students
     */
    protected function replaceCampaignRecipients(WhatsAppCampaign $campaign, Collection $students): void
    {
        $campaign->recipients()->delete();

        $now = now();

        foreach ($students->chunk(500) as $chunk) {
            $rows = $chunk->map(fn (Student $student): array => [
                'whatsapp_campaign_id' => $campaign->id,
                'student_id' => $student->id,
                'phone' => (string) $student->mobile,
                'status' => WhatsAppRecipientStatus::Pending->value,
                'created_at' => $now,
                'updated_at' => $now,
            ])->all();

            WhatsAppCampaignRecipient::query()->insert($rows);
        }

        $campaign->update(['total_recipients' => $students->count()]);
    }

    protected function assertHeaderFilePresent(WhatsAppCampaign $campaign): void
    {
        $campaign->loadMissing('template');
        $format = app(WhatsAppTemplateCatalog::class)->headerFormatForName((string) $campaign->template?->name);

        if (! in_array($format, ['IMAGE', 'VIDEO', 'DOCUMENT'], true)) {
            return;
        }

        $expectedType = match ($format) {
            'VIDEO' => 'video',
            'DOCUMENT' => 'document',
            default => 'image',
        };
        $kind = match ($format) {
            'VIDEO' => 'video',
            'DOCUMENT' => 'PDF',
            default => 'photo',
        };

        $header = $campaign->campaignVariable('_header');
        $type = strtolower(trim((string) (is_array($header) ? ($header['type'] ?? '') : '')));
        $id = trim((string) (is_array($header) ? ($header['id'] ?? '') : ''));

        if ($type !== $expectedType || $id === '') {
            throw new \RuntimeException('This template needs a '.$kind.'. Upload the '.$kind.' on the campaign form, then send again.');
        }
    }

    /**
     * @param  array<string, mixed>|null  $variables
     * @return array<string, mixed>|null
     */
    protected function normalizeCampaignVariables(?array $variables): ?array
    {
        if ($variables === null) {
            return null;
        }

        $normalized = [];
        $preserveArrayKeys = ['_student_marks', '_student_ids', '_student_rolls', '_student_attendance_status', '_student_fee_context', '_manual_fee_notice_context', '_manual', '_header', '_audience_course_ids', '_audience_batch_ids', '_enquiry_ids', '_lead_mobiles', '_lead_school_tag_id', '_lead_class'];

        foreach ($variables as $key => $value) {
            if (is_array($value)) {
                if (in_array($key, $preserveArrayKeys, true)) {
                    $normalized[$key] = $value;

                    continue;
                }

                $nested = collect($value)
                    ->map(fn (mixed $item): string => trim((string) $item))
                    ->filter(fn (string $item): bool => $item !== '')
                    ->values()
                    ->all();

                if ($nested !== []) {
                    $normalized[$key] = $nested;
                }

                continue;
            }

            $string = trim((string) ($value ?? ''));

            if ($string !== '') {
                $normalized[$key] = $string;
            }
        }

        return $normalized === [] ? null : $normalized;
    }

    /**
     * Safely delete a paused campaign along with its recipients and CRM-logged outbound messages.
     */
    public function deletePausedCampaign(WhatsAppCampaign $campaign): void
    {
        if ($campaign->status !== WhatsAppCampaignStatus::Paused) {
            throw new \RuntimeException('Only paused campaigns can be deleted.');
        }

        DB::transaction(function () use ($campaign): void {
            $affectedPhones = [];

            if (Schema::hasTable('meta_whatsapp_messages')) {
                $campaign->recipients()
                    ->select(['id', 'phone'])
                    ->chunkById(500, function (Collection $chunk) use (&$affectedPhones): void {
                        $ids = $chunk->pluck('id')->all();
                        $affectedPhones = array_merge($affectedPhones, $chunk->pluck('phone')->filter()->all());
                        if ($ids !== []) {
                            MetaWhatsAppMessage::query()
                                ->whereIn('whatsapp_campaign_recipient_id', $ids)
                                ->delete();
                        }
                    });
            }

            $campaign->recipients()->delete();
            $campaign->delete();

            if ($affectedPhones !== []) {
                $index = app(WhatsAppConversationIndexService::class);
                foreach (array_unique($affectedPhones) as $phone) {
                    $index->refreshPhone((string) $phone);
                }
            }
        });
    }
}
