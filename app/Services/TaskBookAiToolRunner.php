<?php

namespace App\Services;

use App\Enums\CrmPermission;
use App\Enums\LicenseFeature;
use App\Enums\PaymentStatus;
use App\Models\Admission;
use App\Models\Enquiry;
use App\Models\FeeStructure;
use App\Models\HomeworkAssignment;
use App\Models\Payment;
use App\Models\Student;
use App\Models\StudentCall;
use App\Models\User;
use App\Models\Visit;
use App\Support\CrmAccess;
use App\Support\FeatureGate;
use Carbon\Carbon;

class TaskBookAiToolRunner
{
    public function __construct(
        protected StudentSearchService $students,
        protected AskCrmStudentDataService $studentData,
        protected AskCrmBatchDataService $batchData,
        protected AskCrmStaffDataService $staffData,
        protected BatchStaffAssignmentService $teaching,
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function toolDeclarations(User $user): array
    {
        $tools = [
            [
                'name' => 'lookup_student',
                'description' => 'Search a student by name, roll number, or mobile and return their scoped profile (attendance, homework, exams, cases, and fees if permitted).',
                'parameters' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'query' => ['type' => 'STRING', 'description' => 'Student name, roll number, or mobile number'],
                    ],
                    'required' => ['query'],
                ],
            ],
            [
                'name' => 'attendance_report',
                'description' => 'Get class-wise attendance counts (absent, present, leave) for a date (YYYY-MM-DD), or detailed status for a specific class.',
                'parameters' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'date' => ['type' => 'STRING', 'description' => 'Date in YYYY-MM-DD format (defaults to today)'],
                        'batch_name' => ['type' => 'STRING', 'description' => 'Optional specific class/batch name'],
                    ],
                ],
            ],
            [
                'name' => 'homework_report',
                'description' => 'Get homework assignments given on a date (YYYY-MM-DD), scoped to accessible classes.',
                'parameters' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'date' => ['type' => 'STRING', 'description' => 'Date in YYYY-MM-DD format (defaults to today)'],
                    ],
                ],
            ],
            [
                'name' => 'my_tasks',
                'description' => 'Get the logged-in staff member’s pending follow-up calls, campus visits, and open cases.',
                'parameters' => [
                    'type' => 'OBJECT',
                    'properties' => (object) [],
                ],
            ],
        ];

        if (FeatureGate::enabled(LicenseFeature::Fees) && CrmAccess::canViewFees($user)) {
            $tools[] = [
                'name' => 'fee_report',
                'description' => 'Get total fee collections in a date range and top pending fee balances.',
                'parameters' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'date_from' => ['type' => 'STRING', 'description' => 'Start date YYYY-MM-DD (defaults to today)'],
                        'date_to' => ['type' => 'STRING', 'description' => 'End date YYYY-MM-DD (defaults to today)'],
                    ],
                ],
            ];
        }

        if (FeatureGate::enabled(LicenseFeature::Enquiries)
            && CrmAccess::canAny($user, CrmPermission::LeadsViewAll, CrmPermission::LeadsViewAssigned)) {
            $tools[] = [
                'name' => 'leads_report',
                'description' => 'Get counts of new enquiries/leads, calls logged, campus visits, and admissions in a date range.',
                'parameters' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'date_from' => ['type' => 'STRING', 'description' => 'Start date YYYY-MM-DD (defaults to today)'],
                        'date_to' => ['type' => 'STRING', 'description' => 'End date YYYY-MM-DD (defaults to today)'],
                    ],
                ],
            ];
        }

        return $tools;
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    public function execute(User $user, string $name, array $args): array
    {
        try {
            return match ($name) {
                'lookup_student' => $this->lookupStudent($user, (string) ($args['query'] ?? '')),
                'attendance_report' => $this->attendanceReport($user, $args),
                'fee_report' => $this->feeReport($user, $args),
                'homework_report' => $this->homeworkReport($user, $args),
                'leads_report' => $this->leadsReport($user, $args),
                'my_tasks' => $this->staffData->myTasksSnapshot($user),
                default => ['error' => 'Unknown tool: '.$name],
            };
        } catch (\Throwable $exception) {
            report($exception);

            return ['error' => 'Could not fetch data for '.$name];
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function lookupStudent(User $user, string $query): array
    {
        $query = trim($query);

        if ($query === '') {
            return ['found' => false, 'reason' => 'Empty query'];
        }

        $digits = preg_replace('/\D+/', '', $query) ?? '';
        $isMobile = strlen($digits) === 10 || (strlen($digits) === 12 && str_starts_with($digits, '91'));

        if ($isMobile) {
            $result = $this->students->search($digits, null, viewer: $user);
        } else {
            $result = $this->students->search(null, $query, viewer: $user);

            if ($result['outcome'] === StudentSearchService::OUTCOME_NOT_FOUND && ! str_contains($query, ' ')) {
                $result = $this->students->search(null, null, enrollment: $query, viewer: $user);
            }
        }

        if ($result['outcome'] === StudentSearchService::OUTCOME_NOT_FOUND) {
            return ['found' => false, 'query' => $query];
        }

        if ($result['outcome'] === StudentSearchService::OUTCOME_MULTIPLE) {
            return [
                'found' => false,
                'multiple' => true,
                'matches' => $result['students']->take(6)->map(fn (Student $s): array => [
                    'id' => $s->id,
                    'name' => $s->name,
                    'batch' => $s->activeBatchStudent?->batch?->name,
                ])->values()->all(),
            ];
        }

        /** @var Student $student */
        $student = $result['student'];

        if (! $this->teaching->canViewStudent($user, $student)) {
            return ['found' => false, 'reason' => 'You only have access to students in your assigned batches.'];
        }

        return [
            'found' => true,
            'snapshot' => $this->studentData->snapshot($user, $student),
        ];
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    protected function attendanceReport(User $user, array $args): array
    {
        $date = $this->safeDate($args['date'] ?? null);
        $batchName = trim((string) ($args['batch_name'] ?? ''));

        if ($batchName !== '') {
            return $this->batchData->batchStatusSnapshot($user, $batchName, $date);
        }

        return $this->batchData->schoolAttendanceByClass($user, $date);
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    protected function feeReport(User $user, array $args): array
    {
        if (! FeatureGate::enabled(LicenseFeature::Fees) || ! CrmAccess::canViewFees($user)) {
            return ['allowed' => false, 'reason' => 'No fee permission'];
        }

        $from = $this->safeDate($args['date_from'] ?? null);
        $to = $this->safeDate($args['date_to'] ?? $from);

        $collected = (float) Payment::query()
            ->where('status', PaymentStatus::Active->value)
            ->whereDate('payment_date', '>=', $from)
            ->whereDate('payment_date', '<=', $to)
            ->sum('amount');

        $receiptCount = Payment::query()
            ->where('status', PaymentStatus::Active->value)
            ->whereDate('payment_date', '>=', $from)
            ->whereDate('payment_date', '<=', $to)
            ->count();

        $topPending = FeeStructure::query()
            ->with(['enrollment.student:id,name', 'enrollment.course:id,name'])
            ->where('pending_amount', '>', 0)
            ->orderByDesc('pending_amount')
            ->limit(8)
            ->get()
            ->map(fn (FeeStructure $fs): array => [
                'student' => $fs->enrollment?->student?->name,
                'course' => $fs->enrollment?->course?->name,
                'pending' => round((float) $fs->pending_amount, 2),
            ])
            ->values()
            ->all();

        return [
            'date_from' => $from,
            'date_to' => $to,
            'collected_amount' => round($collected, 2),
            'receipt_count' => $receiptCount,
            'top_pending_students' => $topPending,
        ];
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    protected function homeworkReport(User $user, array $args): array
    {
        if (! FeatureGate::enabled(LicenseFeature::Homework)) {
            return ['enabled' => false];
        }

        $date = $this->safeDate($args['date'] ?? null);
        $query = HomeworkAssignment::query()
            ->with(['batch:id,name', 'subject:id,name'])
            ->whereDate('homework_date', $date);

        if ($this->teaching->shouldLimitToAssignedClasses($user)) {
            $ids = $this->teaching->assignedBatchIds($user);
            $query->whereIn('batch_id', $ids ?: [-1]);
        }

        $items = $query->orderByDesc('id')->limit(15)->get()->map(fn (HomeworkAssignment $hw): array => [
            'batch' => $hw->batch?->name,
            'subject' => $hw->subject?->name,
            'title' => $hw->title,
        ])->values()->all();

        return [
            'date' => $date,
            'total_assignments' => count($items),
            'assignments' => $items,
        ];
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    protected function leadsReport(User $user, array $args): array
    {
        if (! FeatureGate::enabled(LicenseFeature::Enquiries)
            || ! CrmAccess::canAny($user, CrmPermission::LeadsViewAll, CrmPermission::LeadsViewAssigned)) {
            return ['allowed' => false];
        }

        $from = $this->safeDate($args['date_from'] ?? null);
        $to = $this->safeDate($args['date_to'] ?? $from);

        return [
            'date_from' => $from,
            'date_to' => $to,
            'new_enquiries' => Enquiry::query()->whereDate('created_at', '>=', $from)->whereDate('created_at', '<=', $to)->count(),
            'calls_logged' => StudentCall::query()->whereDate('called_at', '>=', $from)->whereDate('called_at', '<=', $to)->count(),
            'campus_visits' => Visit::query()->realCampusVisits()->whereDate('visit_date', '>=', $from)->whereDate('visit_date', '<=', $to)->count(),
            'admissions_created' => Admission::query()->whereDate('created_at', '>=', $from)->whereDate('created_at', '<=', $to)->count(),
        ];
    }

    protected function safeDate(mixed $value): string
    {
        $raw = is_string($value) ? trim($value) : '';

        if ($raw === '') {
            return now()->toDateString();
        }

        try {
            return Carbon::parse($raw)->toDateString();
        } catch (\Throwable) {
            return now()->toDateString();
        }
    }
}
