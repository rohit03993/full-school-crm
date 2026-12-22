<?php

namespace App\Services;

use App\Enums\DocumentType;
use App\Enums\LeadSource;
use App\Enums\LicenseFeature;
use App\Enums\ProfilePhase;
use App\Enums\StudentStatus;
use App\Models\ActivityType;
use App\Models\Admission;
use App\Models\Batch;
use App\Models\Enquiry;
use App\Models\Student;
use App\Models\Visit;
use App\Support\FeatureGate;
use App\Support\MeetingForOptions;
use App\Support\StudentExamMarksMatrix;
use Illuminate\Support\Collection;

class StudentCounterService
{
    public function __construct(
        protected AttendanceService $attendance,
        protected ActivityAttendanceService $activityAttendance,
        protected LeadTimelineService $leadTimeline,
        protected HomeworkCheckService $homeworkChecks,
    ) {}
    /**
     * @return array{
     *     phase: ProfilePhase,
     *     items: array<int, array{label: string, value: int|float|string|null, tab?: string, alert?: bool}>,
     *     recent_activity: Collection<int, array{
     *         type: string,
     *         label: string,
     *         occurred_at: \Illuminate\Support\Carbon,
     *         summary: string,
     *         detail: ?string,
     *         staff_name: ?string,
     *         follow_up_at: ?\Illuminate\Support\Carbon,
     *         status_label: ?string,
     *     }>,
     *     lead_sources: array{
     *         website_count: int,
     *         walk_in_count: int,
     *         meeting_for_counts: array<string, int>,
     *         first_source: ?LeadSource,
     *         latest_source: ?LeadSource,
     *         latest_meeting_for: ?MeetingFor,
     *         latest_intent: ?string,
     *         headline: string,
     *         detail: ?string
     *     },
     *     dossier: ?array{
     *         photo: ?\App\Models\Document,
     *         enrollment: \App\Models\Enrollment,
     *         admission: ?\App\Models\Admission,
     *         fees: ?\App\Models\FeeStructure,
     *         batch: ?Batch,
     *         drop: ?\App\Models\StudentDrop
     *     }
     * }
     */
    public function profile(Student $student): array
    {
        $student->loadMissing([
            'latestEnquiry.schoolTag',
            'latestEnquiry.classTag',
            'activeEnrollment.course',
            'activeEnrollment.feeStructure',
            'activeEnrollment.admission.documents',
            'activeBatchStudent.batch.trainer',
            'latestDrop.batch.trainer',
            'latestDrop.droppedBy',
            'enquiries.schoolTag',
            'enquiries.classTag',
        ]);

        $phase = $this->phaseFor($student);
        $leadSources = $this->leadSourceSummary($student);
        $dossier = $phase === ProfilePhase::Enrolled || $phase === ProfilePhase::ActiveStudent
            ? $this->dossierFor($student)
            : null;

        return [
            'phase' => $phase,
            'items' => $this->countersForPhase($student, $phase, $leadSources),
            'dossier' => $dossier,
            'recent_activity' => $phase->isLeadStage()
                ? $this->leadTimeline->forStudent($student, 5)
                : new Collection,
            'lead_sources' => $leadSources,
        ];
    }

    /**
     * @return array{
     *     website_count: int,
     *     walk_in_count: int,
     *     meeting_for_counts: array<string, int>,
     *     first_source: ?LeadSource,
     *     latest_source: ?LeadSource,
     *     latest_meeting_for: ?string,
     *     latest_intent: ?string,
     *     headline: string,
     *     detail: ?string
     * }
     */
    protected function leadSourceSummary(Student $student): array
    {
        $enquiries = $student->enquiries->sortBy('created_at')->values();

        $websiteCount = $enquiries->where('lead_source', LeadSource::Website)->count();
        $walkInCount = $enquiries->where('lead_source', LeadSource::WalkIn)->count();
        $directAdmissionCount = $enquiries->where('lead_source', LeadSource::DirectAdmission)->count();

        $meetingForCounts = $enquiries
            ->filter(fn (Enquiry $enquiry): bool => filled($enquiry->meeting_for))
            ->reject(fn (Enquiry $enquiry): bool => $enquiry->lead_source?->isSystemEnrollment() ?? false)
            ->groupBy(fn (Enquiry $enquiry): string => (string) $enquiry->meeting_for)
            ->map(fn ($group): int => $group->count())
            ->all();

        /** @var ?Enquiry $first */
        $first = $enquiries->first();
        $latest = $student->latestEnquiry ?? $enquiries->last();

        $firstSource = $first?->lead_source;
        $latestSource = $latest?->lead_source;
        $latestMeetingFor = $latest?->meeting_for;

        return [
            'website_count' => $websiteCount,
            'walk_in_count' => $walkInCount,
            'direct_admission_count' => $directAdmissionCount,
            'meeting_for_counts' => $meetingForCounts,
            'first_source' => $firstSource,
            'latest_source' => $latestSource,
            'latest_meeting_for' => $latestMeetingFor,
            'latest_intent' => $this->latestIntentLabel($latest),
            'current_school' => $latest?->schoolTag?->name,
            'current_class' => filled($latest?->classTag?->name) ? \App\Support\LeadClassName::normalize($latest->classTag->name) : null,
            'headline' => $this->leadSourceHeadline($websiteCount, $walkInCount, $directAdmissionCount, $latestSource),
            'detail' => $this->leadSourceDetail(
                $firstSource,
                $latestSource,
                $websiteCount,
                $walkInCount,
                $directAdmissionCount,
                $meetingForCounts,
            ),
        ];
    }

    protected function latestIntentLabel(?Enquiry $enquiry): ?string
    {
        if (! $enquiry) {
            return null;
        }

        if ($enquiry->lead_source === LeadSource::SchoolList) {
            $school = $enquiry->schoolTag?->name;
            $className = filled($enquiry->classTag?->name) ? \App\Support\LeadClassName::normalize($enquiry->classTag->name) : null;

            if (filled($school)) {
                return filled($className) ? $school.' · Class '.$className : $school;
            }
        }

        if ($enquiry->lead_source?->isSystemEnrollment()) {
            return $enquiry->lead_source->label();
        }

        $source = $enquiry->lead_source?->label();
        $meetingFor = MeetingForOptions::label($enquiry->meeting_for);

        if ($source && $meetingFor) {
            return "{$source} for {$meetingFor}";
        }

        return $meetingFor ?? $source;
    }

    protected function leadSourceHeadline(int $websiteCount, int $walkInCount, int $directAdmissionCount, ?LeadSource $latestSource): string
    {
        if ($directAdmissionCount > 0 && $websiteCount === 0 && $walkInCount === 0) {
            return $directAdmissionCount === 1
                ? 'Direct admission'
                : "{$directAdmissionCount} direct admissions";
        }

        if ($websiteCount > 0 && $walkInCount > 0) {
            return 'Website + Walk-in lead';
        }

        if ($websiteCount > 0) {
            return 'Website lead';
        }

        if ($walkInCount > 0) {
            return 'Walk-in lead';
        }

        return $latestSource?->label() ?? 'Lead';
    }

    protected function leadSourceDetail(
        ?LeadSource $firstSource,
        ?LeadSource $latestSource,
        int $websiteCount,
        int $walkInCount,
        int $directAdmissionCount,
        array $meetingForCounts,
    ): ?string {
        if ($websiteCount === 0 && $walkInCount === 0 && $directAdmissionCount === 0 && $meetingForCounts === []) {
            return null;
        }

        $parts = [];

        if ($directAdmissionCount > 0) {
            $parts[] = $directAdmissionCount === 1
                ? 'Enrolled directly by staff'
                : "{$directAdmissionCount} direct admissions";
        }

        if ($websiteCount > 0) {
            $parts[] = $websiteCount === 1 ? '1 website enquiry' : "{$websiteCount} website enquiries";
        }

        if ($walkInCount > 0) {
            $parts[] = $walkInCount === 1 ? '1 walk-in enquiry' : "{$walkInCount} walk-in enquiries";
        }

        foreach ($meetingForCounts as $value => $count) {
            if ($count <= 0) {
                continue;
            }

            $label = MeetingForOptions::label((string) $value);
            $parts[] = $count === 1 ? "1 for {$label}" : "{$count} for {$label}";
        }

        $detail = implode(' · ', $parts);

        if (
            $firstSource
            && $latestSource
            && $firstSource !== $latestSource
            && in_array($firstSource, [LeadSource::Website, LeadSource::WalkIn], true)
            && in_array($latestSource, [LeadSource::Website, LeadSource::WalkIn], true)
        ) {
            $detail .= ' · First '.$firstSource->label().', latest '.$latestSource->label();
        }

        return $detail;
    }

    protected function phaseFor(Student $student): ProfilePhase
    {
        if ($student->activeEnrollment) {
            return $student->hasActiveBatch()
                ? ProfilePhase::ActiveStudent
                : ProfilePhase::Enrolled;
        }

        if (in_array($student->status, [
            StudentStatus::AdmissionSubmitted,
            StudentStatus::VerificationPending,
            StudentStatus::Approved,
        ], true)) {
            return ProfilePhase::Admission;
        }

        return ProfilePhase::Lead;
    }

    /**
     * @param  array{
     *     website_count: int,
     *     walk_in_count: int,
     *     first_source: ?LeadSource,
     *     latest_source: ?LeadSource,
     *     headline: string,
     *     detail: ?string
     * }  $leadSources
     * @return array<int, array{label: string, value: int|float|string|null}>
     */
    protected function countersForPhase(Student $student, ProfilePhase $phase, array $leadSources): array
    {
        return match ($phase) {
            ProfilePhase::Lead => $this->leadCounters($student, $leadSources),
            ProfilePhase::Admission => $this->admissionCounters($student, $leadSources),
            ProfilePhase::Enrolled => $this->enrolledCounters($student),
            ProfilePhase::ActiveStudent => $this->activeStudentCounters($student),
        };
    }

    /**
     * @return array<int, array{label: string, value: int|float|string|null, tab?: string, alert?: bool}>
     */
    protected function leadCounters(Student $student, array $leadSources): array
    {
        return [
            ['label' => 'Visits', 'value' => $this->inPersonVisitCount($student), 'tab' => 'visits'],
            ['label' => 'Calls', 'value' => $this->telecallingCallCount($student), 'tab' => 'calls'],
            ['label' => 'Enquiries', 'value' => $student->enquiries()->count()],
        ];
    }

    /**
     * @param  array{website_count: int, walk_in_count: int, meeting_for_counts: array<string, int>}  $leadSources
     * @return array<int, array{label: string, value: int|float|string|null}>
     */
    protected function admissionCounters(Student $student, array $leadSources): array
    {
        $admission = $this->latestAdmission($student);

        return [
            ['label' => 'Visits', 'value' => $this->inPersonVisitCount($student), 'tab' => 'visits'],
            ['label' => 'Calls', 'value' => $this->telecallingCallCount($student), 'tab' => 'calls'],
            ['label' => 'Admission', 'value' => $admission?->status?->label() ?? '—', 'tab' => 'documents'],
        ];
    }

    /**
     * @return array<int, array{label: string, value: int|float|string|null, tab?: string, alert?: bool}>
     */
    protected function enrolledCounters(Student $student): array
    {
        return $this->activeStudentCounters($student);
    }

    protected function inPersonVisitCount(Student $student): int
    {
        return Visit::query()
            ->where('student_id', $student->id)
            ->realCampusVisits()
            ->count();
    }

    protected function telecallingCallCount(Student $student): int
    {
        return $student->calls()
            ->whereNull('student_case_id')
            ->count();
    }

    /**
     * @return ?array{
     *     photo: ?\App\Models\Document,
     *     enrollment: \App\Models\Enrollment,
     *     admission: ?Admission,
     *     fees: ?\App\Models\FeeStructure,
     *     batch: ?Batch,
     *     drop: ?\App\Models\StudentDrop
     * }
     */
    protected function dossierFor(Student $student): ?array
    {
        $enrollment = $student->activeEnrollment;

        if (! $enrollment) {
            return null;
        }

        $admission = $enrollment->admission;
        $photo = $admission?->documentForType(DocumentType::Photo)
            ?? $student->profilePhoto();

        $drop = $student->latestDrop;

        return [
            'photo' => $photo,
            'enrollment' => $enrollment,
            'admission' => $admission,
            'fees' => $enrollment->feeStructure,
            'batch' => $student->activeBatchStudent?->batch ?? $drop?->batch,
            'drop' => $drop,
        ];
    }

    /**
     * @return array<int, array{label: string, value: int|float|string|null, tab?: string, alert?: bool}>
     */
    protected function activeStudentCounters(Student $student): array
    {
        $percentage = $this->attendance->percentageForStudent($student);
        $attendanceValue = $percentage !== null ? "{$percentage}%" : '—';

        $counters = [
            [
                'label' => 'Attendance',
                'value' => $attendanceValue,
                'tab' => FeatureGate::enabled(LicenseFeature::Attendance) ? 'attendance' : null,
                'alert' => $percentage !== null && $percentage < 75,
            ],
        ];

        if (FeatureGate::enabled(LicenseFeature::Fees)) {
            $fees = $student->activeEnrollment?->feeStructure;
            $pending = $fees ? (float) $fees->totalCollectiblePending() : 0.0;
            $counters[] = [
                'label' => 'Fees due',
                'value' => $fees
                    ? ($pending > 0 ? '₹'.number_format($pending, 0) : 'Paid')
                    : '—',
                'tab' => 'fees',
                'alert' => $pending > 0,
            ];
        }

        if (FeatureGate::enabled(LicenseFeature::Homework)) {
            $notDoneWeek = $this->homeworkChecks->notDoneCountThisWeek((int) $student->id);
            $counters[] = [
                'label' => 'HW Not Done (week)',
                'value' => $notDoneWeek,
                'tab' => $student->activeBatchStudent ? 'homework' : null,
                'alert' => $notDoneWeek > 0,
            ];
        }

        foreach (ActivityType::query()->enabled()->ordered()->get() as $type) {
            if ($type->supportsScoring()) {
                $counters[] = [
                    'label' => $type->name,
                    'value' => StudentExamMarksMatrix::appearedTestCountForStudent($student, $type->id),
                    'tab' => FeatureGate::enabled(LicenseFeature::Marks) ? 'activities' : null,
                ];

                continue;
            }

            $summary = $this->activityAttendance->attendanceSummaryForStudent($student, $type);

            $counters[] = [
                'label' => $type->name,
                'value' => $summary['total'] > 0
                    ? "{$summary['present']}/{$summary['total']} present"
                    : 0,
                'tab' => FeatureGate::enabled(LicenseFeature::Marks) ? 'activities' : null,
            ];
        }

        return $counters;
    }

    protected function latestAdmission(Student $student): ?Admission
    {
        return $student->admissions()
            ->with('enquiry.course')
            ->latest()
            ->first();
    }
}
