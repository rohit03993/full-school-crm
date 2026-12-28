<?php

namespace App\Services;

use App\Enums\CrmPermission;
use App\Enums\LicenseFeature;
use App\Enums\PaymentStatus;
use App\Enums\StudentCaseStatus;
use App\Enums\StudentStatus;
use App\Models\ActivityAttendance;
use App\Models\Admission;
use App\Models\Enquiry;
use App\Models\ExamWindow;
use App\Models\FeeStructure;
use App\Models\HomeworkAssignment;
use App\Models\Payment;
use App\Models\Student;
use App\Models\StudentCall;
use App\Models\StudentCase;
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
                'description' => 'Search a student by name, roll number, mobile, or student_id and return their scoped profile (attendance, homework, exams, cases, and fees if permitted). Pass date (YYYY-MM-DD) when asked about a specific past day.',
                'parameters' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'query' => ['type' => 'STRING', 'description' => 'Student name, roll number, or mobile number'],
                        'student_id' => ['type' => 'INTEGER', 'description' => 'Optional exact student ID when known'],
                        'date' => ['type' => 'STRING', 'description' => 'Optional date YYYY-MM-DD for historical attendance/homework lookup'],
                    ],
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

        if (FeatureGate::enabled(LicenseFeature::Marks)) {
            $tools[] = [
                'name' => 'exam_report',
                'description' => 'Get recent exams/tests, subject max marks, status, and top scorers or averages (optionally filtered by exam_name or batch_name).',
                'parameters' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'exam_name' => ['type' => 'STRING', 'description' => 'Optional exam or test name filter'],
                        'batch_name' => ['type' => 'STRING', 'description' => 'Optional class/batch name filter'],
                    ],
                ],
            ];
        }

        $tools[] = [
            'name' => 'cases_report',
            'description' => 'Get open student complaints/cases across accessible classes.',
            'parameters' => [
                'type' => 'OBJECT',
                'properties' => [
                    'status' => ['type' => 'STRING', 'description' => 'Optional status: open (default) or closed'],
                ],
            ],
        ];

        if (FeatureGate::enabled(LicenseFeature::Fees) && CrmAccess::canViewFees($user)) {
            $tools[] = [
                'name' => 'fee_report',
                'description' => 'Get total fee collections in a date range and top pending fee balances (optionally filtered by batch_name).',
                'parameters' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'date_from' => ['type' => 'STRING', 'description' => 'Start date YYYY-MM-DD (defaults to today)'],
                        'date_to' => ['type' => 'STRING', 'description' => 'End date YYYY-MM-DD (defaults to today)'],
                        'batch_name' => ['type' => 'STRING', 'description' => 'Optional class/batch name to filter pending fees'],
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
                'lookup_student' => $this->lookupStudent(
                    $user,
                    (string) ($args['query'] ?? ''),
                    isset($args['student_id']) ? (int) $args['student_id'] : null,
                    isset($args['date']) && is_string($args['date']) && trim($args['date']) !== '' ? $this->safeDate($args['date']) : null,
                ),
                'attendance_report' => $this->attendanceReport($user, $args),
                'fee_report' => $this->feeReport($user, $args),
                'homework_report' => $this->homeworkReport($user, $args),
                'exam_report' => $this->examReport($user, $args),
                'cases_report' => $this->casesReport($user, $args),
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
    protected function lookupStudent(User $user, string $query, ?int $studentId = null, ?string $referencedDate = null): array
    {
        if ($studentId !== null && $studentId > 0) {
            $student = Student::query()->find($studentId);

            if (! $student) {
                return ['found' => false, 'student_id' => $studentId];
            }

            if (! $this->teaching->canViewStudent($user, $student)) {
                return ['found' => false, 'reason' => 'You only have access to students in your assigned batches.'];
            }

            return [
                'found' => true,
                'snapshot' => $this->studentData->snapshot($user, $student, $referencedDate),
            ];
        }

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

        $student = null;

        if ($result['outcome'] === StudentSearchService::OUTCOME_MULTIPLE) {
            $matches = $result['students'];
            $needle = mb_strtolower($query);

            $exactMatches = $matches->filter(
                fn (Student $s): bool => mb_strtolower(trim($s->name)) === $needle,
            )->values();

            if ($exactMatches->count() === 1) {
                $student = $exactMatches->first();
            } else {
                $enrolledMatches = $matches->filter(
                    fn (Student $s): bool => $s->status === StudentStatus::Enrolled || $s->activeBatchStudent !== null,
                )->values();

                if ($enrolledMatches->count() === 1) {
                    $student = $enrolledMatches->first();
                } else {
                    return [
                        'found' => false,
                        'multiple' => true,
                        'matches' => $matches->take(6)->map(fn (Student $s): array => [
                            'id' => $s->id,
                            'name' => $s->name,
                            'batch' => $s->activeBatchStudent?->batch?->name,
                            'roll' => $s->activeEnrollment?->enrollment_number,
                            'father_name' => $s->father_name,
                            'status' => $s->status->label(),
                        ])->values()->all(),
                    ];
                }
            }
        } else {
            /** @var Student $student */
            $student = $result['student'];
        }

        if (! $this->teaching->canViewStudent($user, $student)) {
            return ['found' => false, 'reason' => 'You only have access to students in your assigned batches.'];
        }

        return [
            'found' => true,
            'snapshot' => $this->studentData->snapshot($user, $student, $referencedDate),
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

        $summary = $this->batchData->schoolAttendanceByClass($user, $date);
        $classes = $summary['classes'] ?? [];

        $summary['total_present'] = collect($classes)->sum('present');
        $summary['total_absent'] = collect($classes)->sum('absent');
        $summary['total_leave'] = collect($classes)->sum('leave');

        return $summary;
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
        $batchFilter = trim((string) ($args['batch_name'] ?? ''));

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

        $pendingQuery = FeeStructure::query()
            ->with(['enrollment.student:id,name', 'enrollment.student.activeBatchStudent.batch:id,name', 'enrollment.course:id,name'])
            ->where('pending_amount', '>', 0);

        if ($batchFilter !== '') {
            $pendingQuery->whereHas('enrollment.student.activeBatchStudent.batch', function ($q) use ($batchFilter): void {
                $q->whereRaw('LOWER(name) LIKE ?', ['%'.mb_strtolower($batchFilter).'%']);
            });
        }

        $topPending = $pendingQuery
            ->orderByDesc('pending_amount')
            ->limit(10)
            ->get()
            ->map(fn (FeeStructure $fs): array => [
                'student' => $fs->enrollment?->student?->name,
                'batch' => $fs->enrollment?->student?->activeBatchStudent?->batch?->name,
                'course' => $fs->enrollment?->course?->name,
                'pending' => round((float) $fs->pending_amount, 2),
            ])
            ->values()
            ->all();

        return [
            'date_from' => $from,
            'date_to' => $to,
            'batch_filter' => $batchFilter !== '' ? $batchFilter : null,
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

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    protected function examReport(User $user, array $args): array
    {
        if (! FeatureGate::enabled(LicenseFeature::Marks)) {
            return ['enabled' => false];
        }

        $examName = trim((string) ($args['exam_name'] ?? ''));
        $batchName = trim((string) ($args['batch_name'] ?? ''));

        $query = ExamWindow::query()
            ->with(['batch:id,name', 'subjects.courseSubject.subject:id,name'])
            ->orderByDesc('session_date')
            ->orderByDesc('id');

        if ($this->teaching->shouldLimitToAssignedClasses($user)) {
            $ids = $this->teaching->assignedBatchIds($user);
            $query->whereIn('batch_id', $ids ?: [-1]);
        }

        if ($examName !== '') {
            $query->whereRaw('LOWER(test_name) LIKE ?', ['%'.mb_strtolower($examName).'%']);
        }

        if ($batchName !== '') {
            $query->whereHas('batch', fn ($q) => $q->whereRaw('LOWER(name) LIKE ?', ['%'.mb_strtolower($batchName).'%']));
        }

        $windows = $query->limit(6)->get();

        $exams = $windows->map(function (ExamWindow $window): array {
            $subjects = $window->subjects->map(function ($subj): array {
                $top = [];
                if ($subj->activity_session_id) {
                    $top = ActivityAttendance::query()
                        ->with('student:id,name')
                        ->where('attendable_type', \App\Models\ActivitySession::class)
                        ->where('attendable_id', $subj->activity_session_id)
                        ->where('is_present', true)
                        ->whereNotNull('marks_obtained')
                        ->orderByDesc('marks_obtained')
                        ->limit(5)
                        ->get()
                        ->map(fn (ActivityAttendance $row): array => [
                            'student' => $row->student?->name,
                            'marks' => (float) $row->marks_obtained,
                        ])
                        ->values()
                        ->all();
                }

                return [
                    'subject' => $subj->courseSubject?->subject?->name ?? 'Subject',
                    'max_marks' => $subj->max_marks,
                    'has_practical' => (bool) $subj->has_practical,
                    'marks_entered' => $subj->hasMarksEntered(),
                    'top_scorers' => $top,
                ];
            })->values()->all();

            return [
                'test_name' => $window->test_name,
                'batch' => $window->batch?->name,
                'date' => $window->session_date?->toDateString(),
                'status' => $window->status?->value ?? (string) $window->status,
                'subjects' => $subjects,
            ];
        })->values()->all();

        return [
            'count' => count($exams),
            'exams' => $exams,
        ];
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    protected function casesReport(User $user, array $args): array
    {
        $statusArg = strtolower(trim((string) ($args['status'] ?? 'open')));
        $status = $statusArg === 'closed' ? StudentCaseStatus::Closed : StudentCaseStatus::Open;

        $query = StudentCase::query()
            ->with(['student:id,name', 'currentAssignee:id,name'])
            ->where('status', $status->value)
            ->orderByDesc('opened_at')
            ->orderByDesc('id');

        if ($this->teaching->shouldLimitToAssignedClasses($user)) {
            $ids = $this->teaching->assignedBatchIds($user);
            $query->whereHas('student.activeBatchStudent', fn ($q) => $q->whereIn('batch_id', $ids ?: [-1]));
        }

        $total = (clone $query)->count();
        $cases = $query->limit(10)->get()->map(fn (StudentCase $case): array => [
            'case_number' => $case->case_number,
            'student' => $case->student?->name,
            'title' => $case->title,
            'type' => $case->case_type?->label(),
            'assignee' => $case->currentAssignee?->name,
            'opened_at' => $case->opened_at?->format('d M Y'),
        ])->values()->all();

        return [
            'status' => $status->value,
            'total_count' => $total,
            'cases' => $cases,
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
