<?php

namespace App\Services;

use App\Enums\AskCrmIntent;
use App\Enums\AttendanceStatus;
use App\Enums\HomeworkCheckStatus;
use App\Enums\LicenseFeature;
use App\Filament\Pages\AttendancePage;
use App\Filament\Pages\HomeworkCheckPage;
use App\Models\Attendance;
use App\Models\Student;
use App\Models\User;
use App\Support\CrmAccess;
use App\Support\FeatureGate;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class AskCrmService
{
    public function __construct(
        protected StudentSearchService $students,
        protected AttendanceService $attendance,
        protected HomeworkCheckService $homeworkChecks,
        protected AskCrmGeminiService $gemini,
        protected AskCrmStudentDataService $studentData,
        protected AskCrmStaffAssistService $staffAssist,
        protected AskCrmStaffDataService $staffData,
        protected AskCrmBatchDataService $batchData,
    ) {}

    /**
     * @param  list<array{role: string, text: string}>  $history
     * @return array{reply: string, intent: string, student_id: ?int, student_name: ?string, clear_context: bool}
     */
    public function ask(
        User $user,
        string $question,
        array $history = [],
        ?int $contextStudentId = null,
    ): array {
        $question = trim(preg_replace('/\s+/', ' ', $question) ?? '');

        if ($question === '') {
            return $this->result(
                AskCrmIntent::Help,
                'Please type a question — for example: “Tell me about my tasks” or “homework for Abhinav Singh”.',
            );
        }

        if ($this->wantsNewStudentContext($question) && ! filled($this->extractStudentName($question))) {
            return $this->result(
                AskCrmIntent::Help,
                'Got it — I cleared the previous student. Ask about someone else, for example: “homework for Priya Sharma”.',
                clearContext: true,
            );
        }

        $contextStudentId = $contextStudentId ?? $this->inferStudentIdFromHistory($history);

        $contextStudent = $contextStudentId
            ? Student::query()->find($contextStudentId)
            : null;

        if ($contextStudent && ! app(BatchStaffAssignmentService::class)->canViewStudent($user, $contextStudent)) {
            $contextStudent = null;
            $contextStudentId = null;
        }

        if ($this->gemini->isEnabled()) {
            $toolReply = $this->tryToolAgentReply($user, $question, $history, $contextStudent);

            if ($toolReply !== null) {
                return $toolReply;
            }
        }

        [$intent, $name, $useContextStudent] = $this->resolveIntentAndName(
            $question,
            $history,
            $contextStudentId,
            $contextStudent?->name,
        );

        // Staff work / how-to / batch intents never require a student name.
        if (in_array($intent, [AskCrmIntent::Help, AskCrmIntent::MyTasks, AskCrmIntent::HowTo, AskCrmIntent::BatchStatus], true)) {
            return $this->staffIntentReply($user, $intent, $question, $history);
        }

        $referencedDate = $this->extractReferencedDate($question);
        $isFollowUp = $this->isLikelyFollowUp($question) || filled($referencedDate);

        if ($contextStudent && ($this->refersToContextStudent($question) || $isFollowUp)) {
            $useContextStudent = true;
        }

        if ($contextStudent && $this->questionMentionsStudentName($question, $contextStudent->name)) {
            $useContextStudent = true;

            if (filled($name) && ! $this->nameLikelyMatchesStudent($name, $contextStudent->name)) {
                $name = null;
            }
        }

        if (! filled($name) || ! $this->isPlausiblePersonName($name)) {
            $name = null;
        }

        if (filled($name) && $contextStudent) {
            $resolved = $this->resolveStudent($name, $user);

            if ($resolved['outcome'] === StudentSearchService::OUTCOME_FOUND
                && (int) $resolved['student']->id !== (int) $contextStudent->id) {
                $useContextStudent = false;
            }
        }

        if ($intent === AskCrmIntent::Unknown && $contextStudent && ($useContextStudent || $isFollowUp)) {
            $intent = $this->inferIntentFromHistory($history) ?? AskCrmIntent::StudentProfile;
            $useContextStudent = true;
        }

        if ($intent === AskCrmIntent::Unknown && $this->gemini->isEnabled() && $contextStudent && filled($name) === false && $isFollowUp) {
            $intent = AskCrmIntent::StudentProfile;
            $useContextStudent = true;
        }

        if ($intent === AskCrmIntent::Unknown && $this->canResolveStudent($name, $useContextStudent, $contextStudent, $question, $isFollowUp)) {
            $intent = $this->inferIntentFromQuestion($question) ?? AskCrmIntent::StudentProfile;
        }

        // If still unknown and no student — try staff help before failing.
        if ($intent === AskCrmIntent::Unknown && ! filled($name) && ! $useContextStudent) {
            if ($this->looksLikeBatchQuestion($question)) {
                return $this->staffIntentReply($user, AskCrmIntent::BatchStatus, $question, $history);
            }

            if ($this->looksLikeStaffWorkQuestion($question)) {
                return $this->staffIntentReply($user, AskCrmIntent::MyTasks, $question, $history);
            }

            if ($this->looksLikeHowToQuestion($question)) {
                return $this->staffIntentReply($user, AskCrmIntent::HowTo, $question, $history);
            }

            return $this->result(
                $intent,
                "I’m not sure I understood that yet.\n\n".$this->helpReply(),
            );
        }

        if ($intent === AskCrmIntent::Unknown) {
            return $this->result(
                $intent,
                "I’m not sure I understood that yet.\n\n".$this->helpReply(),
            );
        }

        $student = null;

        if ($useContextStudent && $contextStudent) {
            $student = $contextStudent;
        } elseif (filled($name)) {
            $resolved = $this->resolveStudent($name, $user);

            if ($resolved['outcome'] === StudentSearchService::OUTCOME_NOT_FOUND) {
                if ($this->looksLikeStaffWorkQuestion($question)) {
                    return $this->staffIntentReply($user, AskCrmIntent::MyTasks, $question, $history);
                }

                return $this->result(
                    $intent,
                    'I couldn’t find a student matching “'.$name.'”. Try a fuller name, or check spelling.',
                );
            }

            if ($resolved['outcome'] === StudentSearchService::OUTCOME_MULTIPLE) {
                $resolved = $this->disambiguateMultipleStudents($resolved, $question, $contextStudent);

                if ($resolved['outcome'] === StudentSearchService::OUTCOME_FOUND) {
                    $student = $resolved['student'];
                } else {
                    return $this->result(
                        $intent,
                        $this->multipleStudentsReply($name, $resolved['students']),
                    );
                }
            } else {
                $student = $resolved['student'];
            }
        } elseif ($contextStudent && $isFollowUp) {
            $student = $contextStudent;
        } else {
            if ($this->looksLikeStaffWorkQuestion($question)) {
                return $this->staffIntentReply($user, AskCrmIntent::MyTasks, $question, $history);
            }

            return $this->result(
                $intent,
                'Please include the student name — for example: “tell me attendance of Ayyush”. Or ask “tell me about my tasks” for your work queue.',
            );
        }

        /** @var Student $student */
        if (! app(BatchStaffAssignmentService::class)->canViewStudent($user, $student)) {
            return $this->result(
                $intent,
                'You only have access to students in your assigned batches.',
                clearContext: true,
            );
        }

        $student = $student->loadMissing([
            'activeEnrollment.feeStructure',
            'activeBatchStudent.batch',
        ]);

        $snapshot = $this->studentData->snapshot($user, $student, $referencedDate);

        if (filled($referencedDate)) {
            $dateReply = $this->dateSpecificReply($user, $student, $intent, $referencedDate, $snapshot);

            if (filled($dateReply)) {
                return $this->studentResult($user, $student, $intent, $dateReply, $snapshot, $question, $referencedDate);
            }
        }

        $reply = match ($intent) {
            AskCrmIntent::AttendanceToday => $this->attendanceTodayReply($student),
            AskCrmIntent::AttendanceMonth => $this->attendanceMonthReply($student),
            AskCrmIntent::FeePending => $this->isInstallmentQuestion($question)
                ? $this->feeInstallmentsReply($user, $student, $snapshot)
                : $this->feePendingReply($user, $student),
            AskCrmIntent::HomeworkWeek => $this->homeworkWeekReply($student, $snapshot),
            AskCrmIntent::StudentProfile => match (true) {
                $this->isCaseQuestion($question) => $this->casesOpenReply($user, $student, $snapshot),
                $this->isInstallmentQuestion($question) => $this->feeInstallmentsReply($user, $student, $snapshot),
                default => null,
            },
            default => null,
        };

        if (filled($reply)) {
            return $this->studentResult($user, $student, $intent, $reply, $snapshot, $question, $referencedDate);
        }

        if ($this->gemini->isEnabled()) {
            $composed = $this->gemini->composeReply($question, $history, $snapshot);

            if (filled($composed)) {
                return $this->studentResult($user, $student, $intent, $composed, $snapshot, $question, $referencedDate);
            }
        }

        $fallback = $intent === AskCrmIntent::StudentProfile
            ? $this->profileOverviewReply($user, $student, $snapshot)
            : $this->helpReply();

        return $this->studentResult($user, $student, $intent, $fallback, $snapshot, $question, $referencedDate);
    }

    /**
     * @param  list<array{role: string, text: string}>  $history
     * @return array{reply: string, intent: string, student_id: ?int, student_name: ?string, clear_context: bool}
     */
    protected function staffIntentReply(User $user, AskCrmIntent $intent, string $question, array $history): array
    {
        if ($intent === AskCrmIntent::Help) {
            return $this->result($intent, $this->helpReply());
        }

        if ($intent === AskCrmIntent::HowTo) {
            $reply = $this->howToReply($question);

            if ($this->gemini->isEnabled()) {
                $composed = $this->gemini->composeStaffReply($question, $history, [
                    'mode' => 'how_to',
                    'guide' => $reply,
                ]);

                if (filled($composed)) {
                    $reply = $composed;
                }
            }

            return $this->result(AskCrmIntent::HowTo, $reply);
        }

        if ($intent === AskCrmIntent::BatchStatus) {
            return $this->batchStatusIntentReply($user, $question, $history);
        }

        $snapshot = $this->staffData->myTasksSnapshot($user);
        $reply = $this->myTasksReply($snapshot);

        if ($this->gemini->isEnabled()) {
            $composed = $this->gemini->composeStaffReply($question, $history, $snapshot);

            if (filled($composed)) {
                $reply = $composed;
            }
        }

        $reply .= $this->staffWorkLinks($snapshot);

        return $this->result(AskCrmIntent::MyTasks, $reply);
    }

    /**
     * @param  list<array{role: string, text: string}>  $history
     * @return array{reply: string, intent: string, student_id: ?int, student_name: ?string, clear_context: bool}
     */
    protected function batchStatusIntentReply(User $user, string $question, array $history): array
    {
        $batchLabel = $this->extractBatchLabel($question) ?? 'my batch';
        $referencedDate = $this->extractReferencedDate($question);

        $qLower = mb_strtolower($question);
        $wantsCrossClassSummary = str_contains($qLower, 'which class')
            || str_contains($qLower, 'most absent')
            || str_contains($qLower, 'absent the most')
            || str_contains($qLower, 'attendance summary')
            || ($batchLabel === 'my batch' && ! app(BatchStaffAssignmentService::class)->shouldLimitToAssignedClasses($user));

        if ($wantsCrossClassSummary) {
            $date = $referencedDate ?: now()->toDateString();
            $summary = $this->batchData->schoolAttendanceByClass($user, $date);
            $reply = $this->schoolAttendanceSummaryReply($summary, $date);

            $links = [
                AttendancePage::canAccess() ? AttendancePage::getUrl() : null,
                HomeworkCheckPage::canAccess() ? HomeworkCheckPage::getUrl() : null,
            ];
            $linkParts = array_values(array_filter([
                $links[0] ? '[Attendance]('.$links[0].')' : null,
                $links[1] ? '[Homework check]('.$links[1].')' : null,
            ]));
            if ($linkParts !== []) {
                $reply .= "\n\n---\n".implode(' · ', $linkParts);
            }

            return $this->result(
                AskCrmIntent::BatchStatus,
                $reply,
                suggestions: [
                    'Who is absent today?',
                    'Attendance summary yesterday',
                    'Pending homework today',
                ],
            );
        }

        $snapshot = $this->batchData->batchStatusSnapshot($user, $batchLabel, $referencedDate);
        $reply = $this->batchStatusReply($question, $snapshot);

        if ($this->gemini->isEnabled() && ($snapshot['access']['allowed'] ?? false)) {
            $composed = $this->gemini->composeStaffReply($question, $history, $snapshot);

            if (filled($composed)) {
                $reply = $composed;
            }
        }

        $links = $snapshot['links'] ?? [];
        $parts = [];
        if (filled($links['attendance'] ?? null)) {
            $parts[] = '[Attendance]('.$links['attendance'].')';
        }
        if (filled($links['homework'] ?? null)) {
            $parts[] = '[Homework check]('.$links['homework'].')';
        }
        if (filled($links['my_classes'] ?? null)) {
            $parts[] = '[My classes]('.$links['my_classes'].')';
        }
        if ($parts !== []) {
            $reply .= "\n\n---\n".implode(' · ', $parts);
        }

        return $this->result(AskCrmIntent::BatchStatus, $reply);
    }

    /**
     * @param  array<string, mixed>  $snapshot
     */
    protected function batchStatusReply(string $question, array $snapshot): string
    {
        $batch = $snapshot['batch'] ?? [];

        if ($batch['not_found'] ?? false) {
            $suggestions = $batch['ambiguous'] ?? [];
            $extra = $suggestions !== []
                ? "\nDid you mean: ".implode(', ', $suggestions).'?'
                : "\nTry the full class name, or ask “absent in my batch today”.";

            return 'I couldn’t find a class matching “'.($batch['resolved_from'] ?? '').'”.'.$extra;
        }

        if (! ($snapshot['access']['allowed'] ?? false)) {
            return 'You don’t have access to **'.($batch['name'] ?? 'that class').'**. Ask an admin to assign you in My classes.';
        }

        $name = (string) ($batch['name'] ?? 'Class');
        $q = $this->normalizeQuestion($question);
        $wantsHomework = $this->containsAny($q, ['homework', 'home work', ' hw ', 'not done', 'assignment']);
        $wantsAbsent = $this->containsAny($q, ['absent', 'absentees', 'not present', 'kaun absent', 'kitne absent']);

        $lines = ['**'.$name.'** — '.now()->format('d M Y')];

        if ($wantsHomework || ! $wantsAbsent) {
            $homework = $snapshot['homework'] ?? [];
            if (($homework['enabled'] ?? false) === false && array_key_exists('enabled', $homework)) {
                $lines[] = 'Homework is not enabled on this licence.';
            } elseif (is_array($homework)) {
                $today = $homework['today'] ?? [];
                $notDoneCount = (int) ($today['not_done_count'] ?? 0);
                $weekCount = (int) ($homework['this_week_not_done_count'] ?? 0);

                $lines[] = '';
                $lines[] = 'Homework today: **'.$notDoneCount.' Not Done** (marked '.(int) ($today['marked_count'] ?? 0).')';
                $lines[] = 'Students with Not Done this week: **'.$weekCount.'**';

                foreach (array_slice($today['not_done'] ?? [], 0, 8) as $row) {
                    $lines[] = '• '.($row['name'] ?? 'Student')
                        .(filled($row['subject'] ?? null) ? ' — '.$row['subject'] : '');
                }
            }
        }

        if ($wantsAbsent || ! $wantsHomework) {
            $attendance = $snapshot['attendance_today'] ?? [];
            if (($attendance['enabled'] ?? false) === false && array_key_exists('enabled', $attendance)) {
                $lines[] = 'Attendance is not enabled on this licence.';
            } elseif (is_array($attendance)) {
                $counts = $attendance['counts'] ?? [];
                $lines[] = '';
                $lines[] = 'Attendance: **'.(int) ($counts['absent'] ?? 0).' Absent**, '
                    .(int) ($counts['not_marked'] ?? 0).' not marked, '
                    .(int) ($counts['present_or_leave'] ?? 0).' Present/Leave '
                    .'(of '.(int) ($counts['total'] ?? 0).')';

                foreach (array_slice($attendance['absent_or_unmarked'] ?? [], 0, 10) as $row) {
                    $lines[] = '• '.($row['name'] ?? 'Student')
                        .(filled($row['status'] ?? null) ? ' — '.$row['status'] : '');
                }
            }
        }

        return implode("\n", $lines);
    }

    public function extractBatchLabel(string $question): ?string
    {
        $original = trim($question);

        if (preg_match('/\b(?:in|for)\s+(?:the\s+)?(my\s+batch|my\s+class|my\s+classes)\b/iu', $original, $matches)) {
            return mb_strtolower(trim($matches[1]));
        }

        if (preg_match('/\b(?:in|for)\s+(?:the\s+)?(.+?)\s+(?:today|aaj|this\s+week|homework|absent|attendance|hw)\b/iu', $original, $matches)) {
            $label = trim($matches[1], " \t\n\r\0\x0B.,");
            $label = preg_replace('/\b(the|class|batch|students?)\b/iu', ' ', $label) ?? $label;
            $label = trim(preg_replace('/\s+/', ' ', $label) ?? '');

            if (mb_strlen($label) >= 2) {
                return $label;
            }
        }

        if (preg_match('/\b(?:in|for)\s+(?:the\s+)?([A-Za-z0-9][A-Za-z0-9 .()\-\/]{1,40})\s*$/iu', $original, $matches)) {
            $label = trim($matches[1], " \t\n\r\0\x0B.,");
            if (mb_strlen($label) >= 2 && ! preg_match('/\b(today|homework|absent|status)\b/iu', $label)) {
                return $label;
            }
        }

        if (preg_match('/\b(my\s+batch|my\s+class)\b/iu', $original)) {
            return 'my batch';
        }

        return null;
    }

    protected function looksLikeBatchQuestion(string $question): bool
    {
        $q = $this->normalizeQuestion($question);

        if ($this->containsAny($q, [
            'absent in', 'absentees in', 'who is absent', 'kaun absent', 'kitne absent',
            'homework not done in', 'hw not done in', 'not done in', 'absent today in',
            'attendance of class', 'attendance in', 'batch me', 'class me',
            'in my batch', 'in my class', 'my batch today', 'my class today',
        ])) {
            return true;
        }

        return (bool) preg_match('/\b(absent|homework|hw|attendance).{0,40}\b(batch|class)\b/u', $q)
            || (bool) preg_match('/\b(batch|class).{0,40}\b(absent|homework|hw|not done)\b/u', $q);
    }

    /**
     * @param  array<string, mixed>  $snapshot
     */
    protected function myTasksReply(array $snapshot): string
    {
        $counts = $snapshot['counts'] ?? [];
        $name = $snapshot['meta']['user_name'] ?? 'there';

        $lines = [
            'Hi '.$name.' — here’s your CRM work for today:',
            '',
            '• Call queue due: **'.(int) ($counts['call_queue_due'] ?? 0).'**',
            '• Calls made today: **'.(int) ($counts['calls_today'] ?? 0).'** (connected '.(int) ($counts['connected_today'] ?? 0).')',
            '• Follow-ups due: **'.(int) ($counts['followups_due_total'] ?? 0).'**',
            '• Open meetings: **'.(int) ($counts['meetings_open'] ?? 0).'**',
            '• Open cases assigned to you: **'.(int) ($counts['cases_open'] ?? 0).'**',
            '• Exam marks pending: **'.(int) ($counts['exam_marks_pending'] ?? 0).'**',
        ];

        $queue = collect($snapshot['call_queue'] ?? [])->take(5);
        if ($queue->isNotEmpty()) {
            $lines[] = '';
            $lines[] = '**Top call queue:**';
            foreach ($queue as $lead) {
                $label = $lead['follow_up_queue_label'] ?? 'Due';
                $lines[] = '• '.$lead['name'].' — '.$label;
            }
        }

        $meetings = collect($snapshot['meetings_open'] ?? [])->take(3);
        if ($meetings->isNotEmpty()) {
            $lines[] = '';
            $lines[] = '**Open meetings:**';
            foreach ($meetings as $meeting) {
                $lines[] = '• '.($meeting['student_name'] ?? 'Student')
                    .(filled($meeting['enquiry_number'] ?? null) ? ' ('.$meeting['enquiry_number'].')' : '');
            }
        }

        $cases = collect($snapshot['cases_open'] ?? [])->take(3);
        if ($cases->isNotEmpty()) {
            $lines[] = '';
            $lines[] = '**Open cases:**';
            foreach ($cases as $case) {
                $lines[] = '• **'.($case['case_number'] ?? 'Case').'** — '.($case['title'] ?? '')
                    .(filled($case['student_name'] ?? null) ? ' ('.$case['student_name'].')' : '');
            }
        }

        $fees = $snapshot['fees_institute'] ?? [];
        if (($fees['enabled'] ?? false) && ((float) ($fees['overdue_amount'] ?? 0) > 0 || (int) ($fees['overdue_students_count'] ?? 0) > 0)) {
            $lines[] = '';
            $lines[] = '**Fees (institute):** '.(int) ($fees['overdue_students_count'] ?? 0)
                .' students overdue · ₹'.number_format((float) ($fees['overdue_amount'] ?? 0), 2);
        }

        $total = (int) ($counts['call_queue_due'] ?? 0)
            + (int) ($counts['followups_due_total'] ?? 0)
            + (int) ($counts['meetings_open'] ?? 0)
            + (int) ($counts['cases_open'] ?? 0)
            + (int) ($counts['exam_marks_pending'] ?? 0);

        if ($total === 0) {
            $lines[] = '';
            $lines[] = 'You’re clear on personal queues right now. Ask about any student by name when needed.';
        }

        return implode("\n", $lines);
    }

    /**
     * @param  array<string, mixed>  $snapshot
     */
    protected function staffWorkLinks(array $snapshot): string
    {
        $links = $snapshot['links'] ?? [];
        $parts = [];

        if (filled($links['call_queue'] ?? null)) {
            $parts[] = '[Call queue]('.$links['call_queue'].')';
        }
        if (filled($links['my_work'] ?? null)) {
            $parts[] = '[My work]('.$links['my_work'].')';
        }
        if (filled($links['follow_ups'] ?? null)) {
            $parts[] = '[Follow-ups]('.$links['follow_ups'].')';
        }
        if (filled($links['my_classes'] ?? null)) {
            $parts[] = '[My classes]('.$links['my_classes'].')';
        }

        if ($parts === []) {
            return '';
        }

        return "\n\n---\n".implode(' · ', $parts);
    }

    protected function howToReply(string $question): string
    {
        $q = $this->normalizeQuestion($question);

        if ($this->containsAny($q, ['fee', 'payment', 'receipt', 'collect'])) {
            return "To record a fee payment:\n"
                ."1. Open the student profile → **Fees** tab\n"
                ."2. Click **Add Payment**\n"
                ."3. Enter amount, mode, and save — a receipt is generated\n\n"
                .'Tip: ask “fee pending for [student name]” first to confirm the balance.';
        }

        if ($this->containsAny($q, ['homework', 'hw ', ' check'])) {
            return "To mark homework:\n"
                ."1. Go to **Academics → Homework check**\n"
                ."2. Choose batch, subject, and date\n"
                ."3. Mark Done / Not Done for each student\n\n"
                .'Tip: ask “who has homework not done in my batch today?” for a quick list.';
        }

        if ($this->containsAny($q, ['attendance', 'present', 'absent'])) {
            return "To mark attendance:\n"
                ."1. Open **Academics → Attendance** (or your class roster)\n"
                ."2. Select batch and date\n"
                ."3. Mark Present / Absent / Leave\n\n"
                .'Tip: ask “who is absent in Class 11 JEE today?” for absentees.';
        }

        if ($this->containsAny($q, ['call', 'queue', 'lead'])) {
            return "To work your call list:\n"
                ."1. Open **Call queue** (or My call list)\n"
                ."2. Call the next lead and log Connected / Not connected\n"
                ."3. Set a follow-up if needed\n\n"
                .'Tip: ask “tell me about my tasks” for your due counts.';
        }

        if ($this->containsAny($q, ['admission', 'enrol', 'enroll', 'convert'])) {
            return "To convert an enquiry to admission:\n"
                ."1. Open the student / enquiry profile\n"
                ."2. Use **Convert to admission** (or Admissions flow)\n"
                ."3. Confirm course/session, then set up fees\n\n"
                .'After enrolment, assign a batch so attendance and homework work.';
        }

        if ($this->containsAny($q, ['batch', 'assign class', 'assign'])) {
            return "To assign a student to a batch:\n"
                ."1. Open the student profile\n"
                ."2. Click **Assign Batch**\n"
                ."3. Choose the class/batch and save\n\n"
                .'The student then appears in attendance and homework for that batch.';
        }

        if ($this->containsAny($q, ['whatsapp', 'campaign', 'message'])) {
            return "To send WhatsApp from CRM:\n"
                ."1. Open the student profile → **Messages** tab (or WhatsApp campaigns)\n"
                ."2. Pick a template / write the message\n"
                ."3. Send — delivery status shows on the thread\n\n"
                .'Tip: ask “… whatsapp message for parent” to get a copy-paste parent message.';
        }

        if ($this->containsAny($q, ['case', 'complaint'])) {
            return "To open or manage a student case:\n"
                ."1. Open student profile → **Cases** tab (or **My work → My cases**)\n"
                ."2. Open a new case or update an assigned one\n"
                ."3. Add notes and close when resolved\n\n"
                .'Tip: ask “cases open for this student” after talking about them.';
        }

        if ($this->containsAny($q, ['custom field', 'extra field', 'setup'])) {
            return "To add custom fields (blood group, previous school, etc.):\n"
                ."1. Go to **Setup → Custom fields**\n"
                ."2. Choose Student or Enquiry\n"
                ."3. Add label/type and save\n\n"
                .'Fields then appear on student/enquiry forms.';
        }

        return "I can help with CRM how-tos, your work queues, and class lists.\n\n"
            ."Try:\n"
            ."• tell me about my tasks\n"
            ."• who is absent in my batch today?\n"
            ."• how do I record a fee payment?\n"
            ."• how do I assign a batch?\n"
            .'• homework for Abhinav Singh';
    }

    protected function looksLikeStaffWorkQuestion(string $question): bool
    {
        $q = $this->normalizeQuestion($question);

        return $this->containsAny($q, [
            ' my tasks', ' my task', ' my work', 'my queue', 'call queue',
            'pending calls', 'my calls', 'my meetings', 'my cases',
            'follow ups', 'follow-ups', 'what should i do', 'what do i have',
            'today work', 'work today', 'tasks today', 'my pending',
            'tell me about my', 'show my tasks', 'show my work',
            'mere tasks', 'mere task', 'mera kaam', 'mere kaam', 'aaj ke tasks',
            'tasks kya', 'kaam kya',
        ]);
    }

    protected function looksLikeHowToQuestion(string $question): bool
    {
        $q = $this->normalizeQuestion($question);

        return $this->containsAny($q, [
            'how do i', 'how to', 'how can i', 'steps to', 'guide for',
            'kaise', 'kaise kare', 'help with',
        ]);
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @return array{reply: string, intent: string, student_id: ?int, student_name: ?string, clear_context: bool}
     */
    protected function studentResult(
        User $user,
        Student $student,
        AskCrmIntent $intent,
        string $reply,
        array $snapshot,
        string $question,
        ?string $referencedDate = null,
    ): array {
        $reply = $this->staffAssist->enhance($user, $student, $intent, $reply, $snapshot, $question, $referencedDate);

        return $this->result($intent, $reply, (int) $student->id, $student->name);
    }

    /**
     * @param  list<array{role: string, text: string}>  $history
     */
    protected function inferStudentIdFromHistory(array $history): ?int
    {
        foreach (array_reverse($history) as $item) {
            if (($item['role'] ?? '') !== 'user') {
                continue;
            }

            $name = $this->extractStudentName((string) ($item['text'] ?? ''));

            if (! filled($name) || ! $this->isPlausiblePersonName($name)) {
                continue;
            }

            $resolved = $this->resolveStudent($name);

            if ($resolved['outcome'] === StudentSearchService::OUTCOME_FOUND) {
                return (int) $resolved['student']->id;
            }
        }

        return null;
    }

    protected function wantsNewStudentContext(string $question): bool
    {
        $q = $this->normalizeQuestion($question);

        return $this->containsAny($q, [
            ' someone else', ' another student', ' different student', ' new student',
            ' switch student', ' change student', ' other student', ' clear context',
            ' new person', ' kisi aur', ' dusra student', ' naya student',
        ]) || (bool) preg_match('/\b(ask|talk|tell)\s+(about|me)\s+(someone|another)\b/u', trim($question));
    }

    protected function refersToContextStudent(string $question): bool
    {
        $q = $this->normalizeQuestion($question);

        if ($this->containsAny($q, [
            ' this student', ' the student', ' that student', ' same student',
            ' for this student', ' about this student', ' this child', ' the child',
            ' for him', ' for her', ' about him', ' about her', ' uska ', ' uski ', ' uske ',
        ])) {
            return true;
        }

        return (bool) preg_match('/\b(this|that|same|the)\s+(student|child)\b/u', $q);
    }

    protected function isPlausiblePersonName(string $value): bool
    {
        $lower = mb_strtolower(trim($value));

        if ($lower === '' || mb_strlen($lower) < 2) {
            return false;
        }

        foreach ([
            'this student', 'the student', 'that student', 'same student',
            'someone else', 'another student', 'different student', 'other student',
            'cases open', 'open cases', 'open case', 'for this', 'for the', 'and cases',
            'how many', 'what amount', 'installment', 'installments',
            'homework', 'attendance', 'attendence', 'status', 'pending', 'balance',
            'fee', 'fees', 'present', 'absent', 'case', 'cases', 'done', 'not',
            'parent', 'whatsapp', 'message', 'copy',
            'tasks', 'task', 'queue', 'work',
        ] as $phrase) {
            if (str_contains($lower, $phrase)) {
                return false;
            }
        }

        if (in_array($lower, [
            'student', 'cases', 'case', 'open', 'this', 'the', 'and', 'child',
            'homework', 'attendance', 'status', 'pending', 'balance', 'fee', 'fees',
            'present', 'absent', 'done', 'not', 'singh', 'kumar', 'sharma', 'gupta',
            'parent', 'whatsapp', 'message', 'copy', 'tasks', 'task', 'queue', 'work',
        ], true)) {
            return false;
        }

        $tokens = $this->nameTokens($lower);

        foreach ($tokens as $token) {
            if (in_array($token, [
                'aaj', 'school', 'aaya', 'ayi', 'kya', 'hai', 'hain', 'batao', 'btado',
                'what', 'whats', 'how', 'tell', 'show', 'please', 'need', 'want', 'check',
                'homework', 'attendance', 'status', 'pending', 'balance', 'fee', 'fees',
                'present', 'absent', 'done', 'not', 'today', 'week', 'month', 'student',
            ], true)) {
                return false;
            }
        }

        if (count($tokens) === 1 && mb_strlen($tokens[0]) < 4) {
            return false;
        }

        return true;
    }

    protected function questionMentionsStudentName(string $question, string $studentName): bool
    {
        $question = mb_strtolower($question);
        $studentName = mb_strtolower(trim($studentName));

        if ($studentName === '') {
            return false;
        }

        if (str_contains($question, $studentName)) {
            return true;
        }

        $tokens = $this->nameTokens($studentName);

        if (count($tokens) < 2) {
            return false;
        }

        foreach ($tokens as $token) {
            if (mb_strlen($token) < 2 || ! str_contains($question, $token)) {
                return false;
            }
        }

        return true;
    }

    protected function nameLikelyMatchesStudent(string $candidate, string $studentName): bool
    {
        $candidate = mb_strtolower(trim($candidate));
        $studentName = mb_strtolower(trim($studentName));

        if ($candidate === '' || $studentName === '') {
            return false;
        }

        if ($candidate === $studentName || str_contains($studentName, $candidate) || str_contains($candidate, $studentName)) {
            return true;
        }

        $candidateTokens = $this->nameTokens($candidate);
        $studentTokens = $this->nameTokens($studentName);

        return count(array_intersect($candidateTokens, $studentTokens)) >= min(2, count($studentTokens));
    }

    protected function isBetterNameCandidate(?string $current, ?string $candidate): bool
    {
        if (! filled($candidate) || ! $this->isPlausiblePersonName($candidate)) {
            return false;
        }

        if (! filled($current)) {
            return true;
        }

        if (! $this->isPlausiblePersonName($current)) {
            return true;
        }

        $currentTokens = $this->nameTokens($current);
        $candidateTokens = $this->nameTokens($candidate);

        if (count($candidateTokens) > count($currentTokens)) {
            return true;
        }

        if (count($currentTokens) === 1 && count($candidateTokens) >= 2) {
            return true;
        }

        return mb_strlen($candidate) > mb_strlen($current) + 2;
    }

    /**
     * @return list<string>
     */
    protected function nameTokens(string $value): array
    {
        $value = mb_strtolower(trim($value));
        $parts = preg_split('/\s+/u', $value) ?: [];

        return array_values(array_filter($parts, fn (string $part): bool => mb_strlen($part) >= 2));
    }

    /**
     * @param  array{outcome: string, student: ?Student, students: Collection<int, Student>}  $resolved
     * @return array{outcome: string, student: ?Student, students: Collection<int, Student>}
     */
    protected function disambiguateMultipleStudents(array $resolved, string $question, ?Student $contextStudent): array
    {
        $students = $resolved['students'];

        if ($contextStudent && $this->questionMentionsStudentName($question, $contextStudent->name)) {
            $match = $students->firstWhere('id', $contextStudent->id);

            if ($match instanceof Student) {
                return [
                    'outcome' => StudentSearchService::OUTCOME_FOUND,
                    'student' => $match,
                    'students' => new Collection,
                ];
            }
        }

        $ruleName = $this->extractStudentName($question);

        if (filled($ruleName)) {
            $exact = $students->first(
                fn (Student $student): bool => mb_strtolower($student->name) === mb_strtolower($ruleName),
            );

            if ($exact instanceof Student) {
                return [
                    'outcome' => StudentSearchService::OUTCOME_FOUND,
                    'student' => $exact,
                    'students' => new Collection,
                ];
            }
        }

        return $resolved;
    }

    protected function isCaseQuestion(string $question): bool
    {
        $q = $this->normalizeQuestion($question);

        return $this->containsAny($q, [
            ' case', ' cases', 'open case', 'open cases', 'complaint', 'grievance',
            'report a complaint', 'report an issue', 'report issue', 'log case', 'report a case',
        ]) || (bool) preg_match('/\bcases?\s+open\b/u', $q);
    }

    /**
     * @param  array<string, mixed>  $snapshot
     */
    protected function casesOpenReply(User $user, Student $student, array $snapshot): string
    {
        $cases = $snapshot['cases'] ?? [];
        $intro = $this->studentIntro($student);

        if (! ($cases['enabled'] ?? false)) {
            return $intro.' — cases are only for enrolled students.';
        }

        if (($cases['can_view'] ?? true) === false) {
            return 'You don’t have permission to view student cases.';
        }

        $openCases = $cases['open_cases'] ?? [];

        if ($openCases === []) {
            return $intro.' has **no open cases** right now.';
        }

        $lines = collect($openCases)->map(function (array $case): string {
            return '• **'.$case['case_number'].'** — '.$case['title']
                .' ('.$case['type_label'].') · assignee: '.$case['assignee_name']
                .' · opened '.$case['opened_at_label'];
        })->implode("\n");

        $count = count($openCases);

        return $intro.' has **'.$count.' open case'.($count === 1 ? '' : 's')."**:\n".$lines;
    }

    /**
     * Exact search first, then light fuzzy match for small spelling differences (aayush / ayyush).
     *
     * @return array{outcome: string, student: ?Student, students: Collection<int, Student>}
     */
    protected function resolveStudent(string $name, ?User $user = null): array
    {
        $search = $this->students->search(null, $name, viewer: $user);

        if ($search['outcome'] !== StudentSearchService::OUTCOME_NOT_FOUND) {
            return $search;
        }

        $needle = mb_strtolower(trim($name));
        $collapsed = preg_replace('/(.)\1+/u', '$1', $needle) ?? $needle;
        $prefixes = array_values(array_unique(array_filter([
            mb_substr($needle, 0, 2),
            mb_substr($collapsed, 0, 2),
            mb_substr($needle, 0, 1),
        ], fn (string $prefix): bool => mb_strlen($prefix) >= 1)));

        if ($prefixes === []) {
            return $search;
        }

        $candidates = Student::query()
            ->with([
                'activeEnrollment',
                'activeBatchStudent.batch',
            ])
            ->where(function ($query) use ($prefixes): void {
                foreach ($prefixes as $prefix) {
                    $query->orWhereRaw('LOWER(name) LIKE ?', [$prefix.'%']);
                }
            })
            ->orderBy('name')
            ->limit(50)
            ->get();

        $scored = $candidates
            ->map(function (Student $student) use ($needle, $collapsed): ?array {
                $first = mb_strtolower((string) str($student->name)->before(' '));
                $full = mb_strtolower($student->name);
                $firstCollapsed = preg_replace('/(.)\1+/u', '$1', $first) ?? $first;
                $distance = min(
                    levenshtein($needle, $first),
                    levenshtein($collapsed, $first),
                    levenshtein($collapsed, $firstCollapsed),
                    levenshtein($needle, $full),
                );

                if ($distance > 2) {
                    return null;
                }

                return ['student' => $student, 'distance' => $distance];
            })
            ->filter()
            ->sortBy('distance')
            ->values();

        if ($scored->isEmpty()) {
            return $search;
        }

        $bestDistance = (int) $scored->first()['distance'];
        $best = $scored->where('distance', $bestDistance)->pluck('student')->values();

        if ($best->count() === 1) {
            return [
                'outcome' => StudentSearchService::OUTCOME_FOUND,
                'student' => $best->first(),
                'students' => new Collection,
            ];
        }

        return [
            'outcome' => StudentSearchService::OUTCOME_MULTIPLE,
            'student' => null,
            'students' => $best,
        ];
    }

    /**
     * @param  list<array{role: string, text: string}>  $history
     * @return array{0: AskCrmIntent, 1: ?string, 2: bool}
     */
    protected function resolveIntentAndName(
        string $question,
        array $history = [],
        ?int $contextStudentId = null,
        ?string $contextStudentName = null,
    ): array {
        $useContextStudent = false;

        $aiParsed = $this->gemini->parseQuestion(
            $question,
            $history,
            $contextStudentId,
            $contextStudentName,
        );

        $intent = $aiParsed['intent'] ?? null;
        $name = filled($aiParsed['student_name'] ?? null)
            ? $this->cleanNameCandidate($this->stripDatePhrases((string) $aiParsed['student_name']))
            : null;
        $useContextStudent = (bool) ($aiParsed['use_context_student'] ?? false);
        $ruleName = $this->extractStudentName($question);

        if ($this->isBetterNameCandidate($name, $ruleName)) {
            $name = $ruleName;
        } elseif (! filled($name)) {
            $name = $ruleName;
        }

        if ($contextStudentId && $contextStudentName && filled($ruleName)
            && $this->nameLikelyMatchesStudent($ruleName, $contextStudentName)) {
            $useContextStudent = true;
        }

        if ($intent === null || $intent === AskCrmIntent::Unknown) {
            $ruleIntent = $this->detectIntent($question);

            if ($intent === null || ($intent === AskCrmIntent::Unknown && $ruleIntent !== AskCrmIntent::Unknown)) {
                $intent = $ruleIntent;
            }
        }

        if ($contextStudentId && ($this->refersToContextStudent($question) || $this->isLikelyFollowUp($question))) {
            $useContextStudent = true;

            if ($intent === AskCrmIntent::Unknown) {
                $intent = $this->inferIntentFromQuestion($question)
                    ?? $this->inferIntentFromHistory($history)
                    ?? AskCrmIntent::StudentProfile;
            }
        }

        if (! $useContextStudent && ! filled($name)) {
            $name = $this->extractStudentName($question);
        }

        if (filled($name) && ! $this->isPlausiblePersonName($name)) {
            $name = null;
        }

        return [$intent ?? AskCrmIntent::Unknown, $name, $useContextStudent];
    }

    /**
     * @param  list<array{role: string, text: string}>  $history
     */
    protected function inferIntentFromHistory(array $history): ?AskCrmIntent
    {
        $recent = array_slice(array_reverse($history), 0, 6);
        $blob = mb_strtolower(implode(' ', array_map(
            fn (array $item): string => (string) ($item['text'] ?? ''),
            $recent,
        )));

        if ($this->containsAny(' '.$blob.' ', ['homework', 'home work', 'not done', 'done or not', 'assignment'])) {
            return AskCrmIntent::HomeworkWeek;
        }

        if ($this->containsAny(' '.$blob.' ', ['receipt', 'payment', 'paid on'])) {
            return AskCrmIntent::FeePending;
        }

        if ($this->containsAny(' '.$blob.' ', ['call', 'called', 'telecall'])) {
            return AskCrmIntent::StudentProfile;
        }

        if ($this->containsAny(' '.$blob.' ', ['visit', 'campus', 'walk in'])) {
            return AskCrmIntent::StudentProfile;
        }

        if ($this->containsAny(' '.$blob.' ', ['exam', 'marks', 'test', 'mock'])) {
            return AskCrmIntent::StudentProfile;
        }

        if ($this->containsAny(' '.$blob.' ', ['case', 'complaint'])) {
            return AskCrmIntent::StudentProfile;
        }

        if ($this->containsAny(' '.$blob.' ', ['whatsapp', 'message', 'msg'])) {
            return AskCrmIntent::StudentProfile;
        }

        if ($this->containsAny(' '.$blob.' ', ['fee', 'fees', 'pending', 'balance', 'dues', 'bakaya', 'installment', 'tuition'])) {
            return AskCrmIntent::FeePending;
        }

        if ($this->containsAny(' '.$blob.' ', ['this month', 'monthly', 'percentage', 'percent'])) {
            return AskCrmIntent::AttendanceMonth;
        }

        if ($this->containsAny(' '.$blob.' ', ['attendance', 'attendence', 'present', 'absent', 'punch'])) {
            return AskCrmIntent::AttendanceToday;
        }

        return null;
    }

    protected function canResolveStudent(
        ?string $name,
        bool $useContextStudent,
        ?Student $contextStudent,
        string $question,
        bool $isFollowUp,
    ): bool {
        if ($useContextStudent && $contextStudent) {
            return true;
        }

        if (filled($name)) {
            return true;
        }

        if ($contextStudent && $isFollowUp) {
            return true;
        }

        return filled($this->extractStudentName($question));
    }

    protected function inferIntentFromQuestion(string $question): ?AskCrmIntent
    {
        $q = $this->normalizeQuestion($question);

        if ($this->isInstallmentQuestion($question)) {
            return AskCrmIntent::FeePending;
        }

        if ($this->containsAny($q, ['homework', 'home work', 'not done', 'assignment'])) {
            return AskCrmIntent::HomeworkWeek;
        }

        if ($this->containsAny($q, ['fee', 'fees', 'pending', 'balance', 'dues', 'bakaya', 'receipt', 'payment'])) {
            return AskCrmIntent::FeePending;
        }

        if ($this->containsAny($q, ['this month', 'monthly', 'percentage', 'percent'])) {
            return AskCrmIntent::AttendanceMonth;
        }

        if ($this->containsAny($q, ['attendance', 'attendence', 'present', 'absent', 'punch'])) {
            return AskCrmIntent::AttendanceToday;
        }

        if ($this->containsAny($q, ['call', 'called', 'visit', 'exam', 'marks', 'whatsapp', 'message'])) {
            return AskCrmIntent::StudentProfile;
        }

        if ($this->isCaseQuestion($question)) {
            return AskCrmIntent::StudentProfile;
        }

        return null;
    }

    protected function isInstallmentQuestion(string $question): bool
    {
        $q = $this->normalizeQuestion($question);

        return $this->containsAny($q, [
            'installment', 'installments', 'payment schedule', 'due date',
            'kitne installment', 'how many installment', 'fee plan', 'fee structure',
        ]);
    }

    protected function isLikelyFollowUp(string $question): bool
    {
        if ($this->refersToContextStudent($question)) {
            return true;
        }

        if (preg_match('/^\s*and\b/iu', trim($question))) {
            return true;
        }

        $name = $this->extractStudentName($question);

        if (filled($name) && $this->isPlausiblePersonName($name)) {
            return false;
        }

        $q = $this->normalizeQuestion($question);

        if ($this->containsAny($q, [
            ' he ', ' she ', ' his ', ' her ', ' him ', ' has he', 'has she',
            'done or not', 'what is good', 'what about', 'tell me more', 'same student',
            'that mean', 'means', 'explain', 'clarify', ' uska ', ' uski ', ' uske ',
            'and on', 'on that day', 'that date', 'that day',
        ])) {
            return true;
        }

        if ($this->extractReferencedDate($question) !== null) {
            return true;
        }

        return (bool) preg_match('/\b(he|she|his|her|him|uska|uski|uske|kya|hai|hain)\b/u', $q);
    }

    public function extractReferencedDate(string $question): ?string
    {
        $question = trim($question);

        if (preg_match('/\b(\d{4})-(\d{2})-(\d{2})\b/', $question, $matches)) {
            return $this->safeDate((int) $matches[1], (int) $matches[2], (int) $matches[3]);
        }

        if (preg_match('/\b(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})\b/', $question, $matches)) {
            return $this->safeDate((int) $matches[3], (int) $matches[2], (int) $matches[1]);
        }

        if (preg_match('/\b(\d{1,2})\s+(jan(?:uary)?|feb(?:ruary)?|mar(?:ch)?|apr(?:il)?|may|jun(?:e)?|jul(?:y)?|aug(?:ust)?|sep(?:t(?:ember)?)?|oct(?:ober)?|nov(?:ember)?|dec(?:ember)?)\s+(\d{4})\b/i', $question, $matches)) {
            return $this->parseNaturalDate($matches[1].' '.$matches[2].' '.$matches[3]);
        }

        if (preg_match('/\b(jan(?:uary)?|feb(?:ruary)?|mar(?:ch)?|apr(?:il)?|may|jun(?:e)?|jul(?:y)?|aug(?:ust)?|sep(?:t(?:ember)?)?|oct(?:ober)?|nov(?:ember)?|dec(?:ember)?)\s+(\d{1,2}),?\s+(\d{4})\b/i', $question, $matches)) {
            return $this->parseNaturalDate($matches[1].' '.$matches[2].' '.$matches[3]);
        }

        return null;
    }

    protected function parseNaturalDate(string $value): ?string
    {
        try {
            return Carbon::parse($value)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    protected function safeDate(int $year, int $month, int $day): ?string
    {
        if (! checkdate($month, $day, $year)) {
            return null;
        }

        return sprintf('%04d-%02d-%02d', $year, $month, $day);
    }

    /**
     * @param  array<string, mixed>  $snapshot
     */
    protected function dateSpecificReply(User $user, Student $student, AskCrmIntent $intent, string $date, array $snapshot): ?string
    {
        $intro = $this->studentIntro($student);
        $formattedDate = Carbon::parse($date)->format('d M Y');

        if ($intent === AskCrmIntent::HomeworkWeek || $intent === AskCrmIntent::StudentProfile) {
            $homework = $snapshot['homework']['on_referenced_date'] ?? null;

            if (! is_array($homework)) {
                return null;
            }

            if (! ($homework['marked'] ?? false)) {
                return $intro.' has **no homework check recorded** for '.$formattedDate.'.';
            }

            $checks = collect($homework['checks'] ?? []);
            $done = (int) ($homework['done_count'] ?? 0);
            $notDone = (int) ($homework['not_done_count'] ?? 0);

            if ($notDone > 0 && $done === 0) {
                $details = $this->homeworkCheckDetails($checks, HomeworkCheckStatus::NotDone->label());

                return $intro.' homework on '.$formattedDate.' was marked **Not Done**'
                    .($details !== '' ? ': '.$details.'.' : ' ('.$notDone.' subject'.($notDone === 1 ? '' : 's').').');
            }

            if ($done > 0 && $notDone === 0) {
                return $intro.' homework on '.$formattedDate.' was marked **Done** ('.$done.' subject'.($done === 1 ? '' : 's').').';
            }

            return $intro.' on '.$formattedDate.': **Done '.$done.'**, **Not Done '.$notDone.'**.';
        }

        if ($intent === AskCrmIntent::AttendanceToday || $intent === AskCrmIntent::AttendanceMonth || $intent === AskCrmIntent::StudentProfile) {
            $attendance = $snapshot['attendance']['on_referenced_date']['record'] ?? null;

            if (! is_array($attendance)) {
                return null;
            }

            $status = (string) ($attendance['status'] ?? 'not_marked');

            if ($status === 'not_marked') {
                return $intro.' has **no attendance mark** for '.$formattedDate.'.';
            }

            return $intro.' was **'.$status.'** on '.$formattedDate.'.';
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $snapshot
     */
    protected function profileOverviewReply(?User $user, Student $student, array $snapshot): string
    {
        $intro = $this->studentIntro($student);
        $counters = collect($snapshot['profile_summary']['counters'] ?? [])
            ->map(fn (array $item): string => ($item['label'] ?? '').': '.($item['value'] ?? '—'))
            ->implode(' · ');

        return $intro."\n".$counters;
    }

    public function detectIntent(string $question): AskCrmIntent
    {
        $q = $this->normalizeQuestion($question);

        if ($this->containsAny($q, ['help', 'what can you', 'example', 'examples', 'how to ask', 'what do you do'])) {
            return AskCrmIntent::Help;
        }

        if ($this->looksLikeHowToQuestion($question)) {
            return AskCrmIntent::HowTo;
        }

        if ($this->looksLikeBatchQuestion($question)) {
            return AskCrmIntent::BatchStatus;
        }

        if ($this->looksLikeStaffWorkQuestion($question)) {
            return AskCrmIntent::MyTasks;
        }

        $mentionsFee = $this->containsAny($q, [
            'fee', 'fees', 'pending', 'balance', 'due', 'dues', 'outstanding', 'bakaya', 'baaki fee', 'kitna fee',
            'installment', 'installments', 'payment schedule', 'tuition', 'kitne installment',
        ]);
        $mentionsHomework = $this->containsAny($q, [
            'homework', 'home work', ' hw ', 'not done', 'assignment', 'ghar ka kaam',
        ]) || preg_match('/\bhw\b/u', $q);
        $mentionsAttendance = $this->containsAny($q, [
            'attendance', 'attendence', 'present', 'absent', 'punch', 'check in', 'check-in', 'checked in',
            'aaya', 'ayi', 'kitne din', 'kitna attendance',
        ]);
        $mentionsMonth = $this->containsAny($q, [
            'percent', 'percentage', '%', 'this month', 'month', 'monthly', 'mtd', 'month to date',
        ]);

        // Prefer the most specific topic when several keywords appear.
        if ($mentionsFee && ! $mentionsAttendance && ! $mentionsHomework) {
            return AskCrmIntent::FeePending;
        }

        if ($mentionsHomework && ! $mentionsAttendance) {
            return AskCrmIntent::HomeworkWeek;
        }

        if ($mentionsFee && ($mentionsAttendance || $mentionsHomework)) {
            // "fee pending" usually wins when fee words are strong.
            if ($this->containsAny($q, ['fee', 'fees', 'balance', 'dues', 'bakaya'])) {
                return AskCrmIntent::FeePending;
            }
        }

        if ($mentionsAttendance) {
            return $mentionsMonth ? AskCrmIntent::AttendanceMonth : AskCrmIntent::AttendanceToday;
        }

        if ($mentionsFee) {
            return AskCrmIntent::FeePending;
        }

        if ($mentionsHomework) {
            return AskCrmIntent::HomeworkWeek;
        }

        // Soft fallback: "tell me about X" / "status of X" with a name → attendance today.
        if ($this->containsAny($q, ['tell me', 'show me', 'status', 'batao', 'btado', 'update'])
            && filled($this->extractStudentName($question))) {
            return AskCrmIntent::AttendanceToday;
        }

        return AskCrmIntent::Unknown;
    }

    protected function stripParentWhatsAppPhrases(string $question): string
    {
        $question = trim($question);

        foreach ([
            'whatsapp message for parent',
            'whatsapp for parent',
            'message for parent',
            'parent whatsapp',
            'whatsapp copy for parent',
            'whatsapp msg for parent',
            'parent message',
        ] as $phrase) {
            $question = (string) preg_replace('/\s*(?:—|--|–|-)?\s*'.preg_quote($phrase, '/').'\s*$/iu', '', $question);
        }

        return trim($question);
    }

    public function extractStudentName(string $question): ?string
    {
        $original = trim($question);
        $original = $this->stripParentWhatsAppPhrases($original);
        $original = preg_replace('/\s*(?:--|—|–)\s*/u', ' — ', $original) ?? $original;

        // 1–4 name tokens; do not start with common English/Hinglish filler words.
        $namePart = '(?!(?:what|whats|is|are|the|a|an|of|for|tell|me|how|much|show|give|get|please|can|could|would|will|you|your|my|hi|hello|hey|dear|sir|madam|check|find|search|need|want|share|send|do|does|did|have|has|today|this|month|fee|fees|homework|attendance|attendence|pending|balance|status|about|student|many|installment|installments|amount|ka|ki|ke|kitna|kitne)\b)([A-Za-z][A-Za-z.\']+(?:\s+[A-Za-z][A-Za-z.\']+){0,3})';

        // "can you tell me about aarav bindal attendance" / "about Priya Sharma"
        if (preg_match('/\babout\s+'.$namePart.'(?:\s+(?:attendance|attendence|fee|fees|homework|pending|balance|status|marks|exam|exams|profile|details|today|this)|\s*[?.!]|$)/ui', $original, $matches)) {
            $name = $this->cleanNameCandidate($matches[1]);
            if (filled($name)) {
                return $name;
            }
        }

        // "ABHINAV SINGH - homework for 9 aug 2026" / "AARJAV JAIN — how many installments..."
        if (preg_match('/^'.$namePart.'\s*(?:—|–|-|:)\s*/ui', $original, $matches)) {
            $name = $this->cleanNameCandidate($matches[1]);
            if (filled($name)) {
                return $name;
            }
        }

        // "Ayyush Sharma ka fee..." / "Ayyush ka attendance"
        if (preg_match('/\b'.$namePart.'\s+(?:ka|ki|ke)\s+(?:fee|fees|homework|attendance|attendence|balance|pending|status|installment|installments)\b/ui', $original, $matches)) {
            $name = $this->cleanNameCandidate($matches[1]);
            if (filled($name)) {
                return $name;
            }
        }

        // "ABHINAV SINGH what is the homework status"
        if (preg_match('/^'.$namePart.'\s+(?:what|whats|what\'s|how|tell|show|please|can|could|i|need|want|give|check|is|are)\b/ui', $original, $matches)) {
            $name = $this->cleanNameCandidate($matches[1]);
            if (filled($name)) {
                return $name;
            }
        }

        // "attendance of Aayush" / "fees for Aayush Yadav"
        if (preg_match('/\b(?:of|for)\s+'.$namePart.'(?:\s+(?:today|this|month|week|please|now|sir|ji)|\s*[?.!]|$)/ui', $original, $matches)) {
            $name = $this->cleanNameCandidate($matches[1]);
            if (filled($name)) {
                return $name;
            }
        }

        // "Aayush's attendance" / "Aayush attendance"
        if (preg_match('/\b'.$namePart.'(?:[’\']s)?\s+(?:attendance|attendence|fee|fees|homework|balance|pending|status)\b/ui', $original, $matches)) {
            $name = $this->cleanNameCandidate($matches[1]);
            if (filled($name)) {
                return $name;
            }
        }

        // "attendance Aayush" / "fee pending Aayush Yadav"
        if (preg_match('/\b(?:attendance|attendence|fee|fees|homework|pending|balance)\s+'.$namePart.'(?:\s*[?.!]|$)/ui', $original, $matches)) {
            $name = $this->cleanNameCandidate($matches[1]);
            if (filled($name)) {
                return $name;
            }
        }

        $stripped = preg_replace(
            '/\b(what|whats|what\'s|is|are|the|a|an|of|for|today|this|month|monthly|percentage|percent|attendance|attendence|present|absent|fee|fees|pending|balance|due|dues|homework|home\s*work|not|done|week|how|much|many|tell|me|about|student|please|can|you|show|check|status|punch|give|get|batao|btado|sir|ji|now|update|kitna|kitne|good|or|has|he|she|his|her|him|mean|means|installment|installments|amount|have|it|and|what|aaj|school|aaya|ayi|kya|hai|hain|parent|whatsapp|message|copy|send|ka|ki|ke)\b/iu',
            ' ',
            $original,
        ) ?? '';
        $stripped = preg_replace('/[?.,!—–-]/', ' ', $stripped) ?? '';
        $name = $this->cleanNameCandidate($stripped);

        return filled($name) ? $name : null;
    }

    protected function normalizeQuestion(string $question): string
    {
        $q = mb_strtolower(trim($question));
        $q = str_replace(['’', '`'], "'", $q);
        $q = preg_replace('/[?.,!;:]+/u', ' ', $q) ?? $q;
        $q = preg_replace('/\s+/u', ' ', $q) ?? $q;

        return ' '.$q.' ';
    }

    /**
     * @param  list<string>  $needles
     */
    protected function containsAny(string $haystack, array $needles): bool
    {
        foreach ($needles as $needle) {
            if ($needle !== '' && str_contains($haystack, $needle)) {
                return true;
            }
        }

        return false;
    }

    protected function stripDatePhrases(string $text): string
    {
        $text = preg_replace('/\b\d{4}-\d{2}-\d{2}\b/', ' ', $text) ?? $text;
        $text = preg_replace('/\b\d{1,2}[\/\-]\d{1,2}[\/\-]\d{4}\b/', ' ', $text) ?? $text;

        $months = 'jan(?:uary)?|feb(?:ruary)?|mar(?:ch)?|apr(?:il)?|may|jun(?:e)?|jul(?:y)?|aug(?:ust)?|sep(?:t(?:ember)?)?|oct(?:ober)?|nov(?:ember)?|dec(?:ember)?';
        $text = preg_replace('/\b\d{1,2}\s+'.$months.'\s+\d{2,4}\b/i', ' ', $text) ?? $text;
        $text = preg_replace('/\b'.$months.'\s+\d{1,2},?\s+\d{2,4}\b/i', ' ', $text) ?? $text;
        $text = preg_replace('/\b(for|on|at)\s+\d{1,2}\b/i', ' ', $text) ?? $text;

        return trim(preg_replace('/\s+/', ' ', $text) ?? '');
    }

    protected function cleanNameCandidate(string $value): ?string
    {
        $value = $this->stripDatePhrases($value);
        $value = trim(preg_replace('/\s+/', ' ', $value) ?? '');
        $value = trim($value, " \t\n\r\0\x0B.,'\"-");

        $value = preg_replace(
            '/\b(what|whats|is|are|the|a|an|of|for|tell|me|how|much|show|give|get|please|attendance|attendence|fee|fees|homework|pending|balance|today|this|month|week|status|about|student|ka|ki|ke|kitna|kitne)\b/iu',
            ' ',
            $value,
        ) ?? $value;
        $value = trim(preg_replace('/\s+/', ' ', $value) ?? '');

        if ($value === '' || mb_strlen($value) < 2) {
            return null;
        }

        if (! $this->isPlausiblePersonName($value)) {
            return null;
        }

        return $value;
    }

    protected function attendanceTodayReply(Student $student): string
    {
        if (! FeatureGate::enabled(LicenseFeature::Attendance)) {
            return 'Attendance is not enabled on this licence.';
        }

        $batch = $student->activeBatchStudent?->batch;
        $intro = $this->studentIntro($student);

        if (! $batch) {
            return $intro.' is not assigned to an active class, so I can’t check today’s attendance.';
        }

        $row = Attendance::query()
            ->where('student_id', $student->id)
            ->where('batch_id', $batch->id)
            ->whereDate('attendance_date', now()->toDateString())
            ->first();

        if (! $row) {
            return $intro.' has **no attendance mark yet for today** in '.$batch->name.".\n\nWould you like me to check **yesterday's attendance** or **this month's attendance %**?";
        }

        $status = $row->status instanceof AttendanceStatus
            ? $row->status->label()
            : (string) $row->status;

        $extra = '';

        if ($row->checked_in_at) {
            $extra .= ' Checked in at '.$row->checked_in_at->format('h:i A').'.';
        }

        if ($row->checked_out_at) {
            $extra .= ' Checked out at '.$row->checked_out_at->format('h:i A').'.';
        }

        return $intro.' is marked **'.$status.'** today in '.$batch->name.'.'.$extra;
    }

    protected function attendanceMonthReply(Student $student): string
    {
        if (! FeatureGate::enabled(LicenseFeature::Attendance)) {
            return 'Attendance is not enabled on this licence.';
        }

        $intro = $this->studentIntro($student);
        $summary = $this->attendance->monthToDateSummaryForStudent($student);

        if ($summary === null) {
            return $intro.' doesn’t have enough attendance data for this month yet (no active class or working days).';
        }

        return $intro.' has **'.$summary['percentage'].'%** attendance this month'
            .' ('.$summary['period_label'].'): '
            .$summary['credited_days'].' credited / '.$summary['expected_days'].' working days'
            .' — Present '.$summary['present_days']
            .', Leave '.$summary['leave_days']
            .', Absent '.$summary['absent_days'].'.';
    }

    protected function feePendingReply(?User $user, Student $student): string
    {
        if (! FeatureGate::enabled(LicenseFeature::Fees)) {
            return 'Fees is not enabled on this licence.';
        }

        if ($user !== null && ! CrmAccess::canViewFees($user)) {
            return 'You don’t have permission to view fee balances. Ask an admin if you need access.';
        }

        $intro = $this->studentIntro($student);
        $fees = $student->activeEnrollment?->feeStructure;

        if (! $fees) {
            return $intro.' has no active fee structure on file.';
        }

        $tuitionPending = (float) $fees->pending_amount;
        $totalPending = (float) $fees->totalCollectiblePending();
        $paid = (float) $fees->paid_amount;

        $reply = $intro.' has **₹'.number_format($tuitionPending, 2).'** tuition pending'
            .' (paid so far: ₹'.number_format($paid, 2).').';

        if ($totalPending > $tuitionPending + 0.009) {
            $reply .= ' Including other collectible charges, total due is **₹'.number_format($totalPending, 2).'**.';
        } elseif ($tuitionPending <= 0.009) {
            $reply .= ' Looks clear on tuition — nice!';
        }

        return $reply;
    }

    /**
     * @param  array<string, mixed>  $snapshot
     */
    protected function feeInstallmentsReply(?User $user, Student $student, array $snapshot): string
    {
        if (! FeatureGate::enabled(LicenseFeature::Fees)) {
            return 'Fees is not enabled on this licence.';
        }

        $fees = $snapshot['fees'] ?? [];

        if (! ($fees['enabled'] ?? false)) {
            return 'Fees is not enabled on this licence.';
        }

        if (! ($fees['can_view'] ?? false)) {
            return 'You don’t have permission to view fee details. Ask an admin if you need access.';
        }

        if (! ($fees['has_fee_structure'] ?? false)) {
            return $this->studentIntro($student).' has no active fee structure on file.';
        }

        $installments = $fees['installments'] ?? [];
        $intro = $this->studentIntro($student);

        if ($installments === []) {
            $netFee = (float) ($fees['net_fee'] ?? 0);
            $pending = (float) ($fees['tuition_pending'] ?? 0);

            return $intro.' has **no installment schedule** — net tuition is **₹'.number_format($netFee, 2)
                .'** with **₹'.number_format($pending, 2).'** remaining.';
        }

        $count = (int) ($fees['installment_count'] ?? count($installments));
        $lines = collect($installments)->map(function (array $row): string {
            $label = (string) ($row['label'] ?? 'Installment');
            $amount = (float) ($row['amount'] ?? 0);
            $paid = (float) ($row['paid_amount'] ?? 0);
            $balance = (float) ($row['pending_amount'] ?? max(0, $amount - $paid));
            $due = filled($row['due_date'] ?? null) ? ' · due '.$row['due_date'] : '';
            $status = filled($row['status'] ?? null) ? ' · '.$row['status'] : '';

            return '• **'.$label.'**: ₹'.number_format($amount, 2)
                .$due
                .' (paid ₹'.number_format($paid, 2).', balance ₹'.number_format($balance, 2).')'
                .$status;
        })->implode("\n");

        return $intro.' has **'.$count.' installment'.($count === 1 ? '' : 's')."**:\n".$lines;
    }

    /**
     * @param  array<string, mixed>|null  $snapshot
     */
    protected function homeworkWeekReply(Student $student, ?array $snapshot = null): string
    {
        if (! FeatureGate::enabled(LicenseFeature::Homework)) {
            return 'Homework is not enabled on this licence.';
        }

        $intro = $this->studentIntro($student);
        $homework = is_array($snapshot['homework'] ?? null)
            ? $snapshot['homework']
            : $this->studentData->homeworkSnapshot((int) $student->id);
        $today = $homework['today'] ?? [];
        $week = $homework['this_week'] ?? [];

        if (($today['unmarked_today'] ?? true) && ($today['marked_count'] ?? 0) === 0) {
            $weekNotDone = (int) ($week['not_done_count'] ?? 0);

            if ($weekNotDone > 0) {
                return $intro.' has **no homework marked for today yet**, but has **'.$weekNotDone.' Not Done** mark'.($weekNotDone === 1 ? '' : 's').' earlier this week.';
            }

            $recentNotDone = $this->latestNotDoneHomeworkCheck($homework);

            if ($recentNotDone !== null) {
                return $this->recentNotDoneHomeworkReply($intro, $recentNotDone);
            }

            return $intro.' has **no homework marked for today yet** and **no recent Not Done marks**. Homework may not have been checked yet.';
        }

        $todayDone = (int) ($today['done_count'] ?? 0);
        $todayNotDone = (int) ($today['not_done_count'] ?? 0);

        if ($todayNotDone > 0) {
            return $intro.' has **Not Done** homework today ('.$todayNotDone.' mark'.($todayNotDone === 1 ? '' : 's').').';
        }

        if ($todayDone > 0) {
            return $intro.' has homework marked **Done** today ('.$todayDone.' subject'.($todayDone === 1 ? '' : 's').').';
        }

        $count = (int) ($week['not_done_count'] ?? 0);

        if ($count < 1) {
            return $intro.' has **no Not Done homework marks this week**.';
        }

        return $intro.' has **'.$count.' Not Done** homework mark'.($count === 1 ? '' : 's').' this week.';
    }

    /**
     * @param  array<string, mixed>  $homework
     * @return array<string, mixed>|null
     */
    protected function latestNotDoneHomeworkCheck(array $homework): ?array
    {
        foreach ($homework['recent_checks'] ?? [] as $check) {
            if (! is_array($check)) {
                continue;
            }

            if (($check['status'] ?? '') === HomeworkCheckStatus::NotDone->label()) {
                return $check;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $check
     */
    protected function recentNotDoneHomeworkReply(string $intro, array $check): string
    {
        $date = filled($check['date'] ?? null)
            ? Carbon::parse((string) $check['date'])->format('d M Y')
            : 'a recent date';
        $subject = trim((string) ($check['subject'] ?? 'homework'));
        $topic = trim((string) ($check['topic'] ?? ''));
        $detail = $topic !== '' ? $subject.' — '.$topic : $subject;

        return $intro.' has **no homework marked for today**. Latest check: **Not Done** on '.$date.' ('.$detail.').';
    }

    /**
     * @param  \Illuminate\Support\Collection<int, array<string, mixed>>  $checks
     */
    protected function homeworkCheckDetails(Collection $checks, string $statusLabel): string
    {
        return $checks
            ->where('status', $statusLabel)
            ->map(function (array $check): string {
                $subject = trim((string) ($check['subject'] ?? 'Subject'));
                $topic = trim((string) ($check['topic'] ?? ''));

                return $topic !== '' ? $subject.' — '.$topic : $subject;
            })
            ->implode('; ');
    }

    protected function studentIntro(Student $student): string
    {
        $bits = [$student->name];
        $batch = $student->activeBatchStudent?->batch?->name;
        $roll = $student->activeEnrollment?->enrollment_number;

        if (filled($batch)) {
            $bits[] = $batch;
        }

        if (filled($roll)) {
            $bits[] = 'Roll '.$roll;
        }

        if (count($bits) === 1) {
            return $bits[0];
        }

        return $bits[0].' ('.implode(' · ', array_slice($bits, 1)).')';
    }

    /**
     * @param  Collection<int, Student>  $students
     */
    protected function multipleStudentsReply(string $name, Collection $students): string
    {
        $lines = $students->take(8)->map(function (Student $student): string {
            $batch = $student->activeBatchStudent?->batch?->name ?? 'No class';
            $roll = $student->activeEnrollment?->enrollment_number ?? '—';

            return '• '.$student->name.' — '.$batch.' · Roll '.$roll;
        })->implode("\n");

        return 'I found more than one student matching “'.$name.'”:'."\n".$lines
            ."\n\nAsk again with a fuller name, or add the class/roll — for example: “attendance of Ayyush Sharma today”.";
    }

    protected function helpReply(): string
    {
        return "I’m your CRM assistant for staff — ask about **your work**, **a class**, or **any student**.\n\n"
            ."Your work:\n"
            ."• tell me about my tasks\n"
            ."• who is absent in my batch today?\n"
            ."• how do I record a fee payment?\n\n"
            ."Students:\n"
            ."• ABHINAV SINGH - homework for 9 Aug 2026\n"
            ."• ABHINAV SINGH homework status — whatsapp message for parent\n"
            ."• how much fee pending for Ayyush\n"
            ."• and cases open for this student\n\n"
            .'Use **Clear chat** anytime to start fresh.';
    }

    /**
     * Parent-scoped TaskBook AI: automatically locks onto the student(s) registered
     * with the logged-in parent's mobile number and never exposes other students.
     *
     * @param  list<array{role: string, text: string}>  $history
     * @return array{reply: string, intent: string, student_id: int, student_name: string}
     */
    public function askForParent(
        Student $activeStudent,
        string $question,
        array $history = [],
    ): array {
        $question = trim(preg_replace('/\s+/', ' ', $question) ?? '');
        $siblings = filled($activeStudent->mobile)
            ? app(StudentAuthService::class)->findStudentsByLoginMobile((string) $activeStudent->mobile)
            : collect([$activeStudent]);

        if (! $siblings->contains('id', $activeStudent->id)) {
            $siblings->prepend($activeStudent);
        }

        $targetStudent = $this->matchSiblingFromQuestion($siblings, $question) ?? $activeStudent;

        if ($question === '') {
            return [
                'reply' => 'Hi! Ask me about '.$targetStudent->name.'’s attendance, homework, exam marks, or fee balance.',
                'intent' => AskCrmIntent::Help->value,
                'student_id' => (int) $targetStudent->id,
                'student_name' => (string) $targetStudent->name,
            ];
        }

        $targetStudent = $targetStudent->loadMissing([
            'activeEnrollment.feeStructure',
            'activeBatchStudent.batch',
        ]);

        $referencedDate = $this->extractReferencedDate($question);
        $intent = $this->detectIntent($question);
        if ($intent === AskCrmIntent::Unknown) {
            $intent = $this->inferIntentFromQuestion($question) ?? AskCrmIntent::StudentProfile;
        }

        $snapshot = $this->studentData->parentSnapshot($targetStudent, $referencedDate);

        if ($this->gemini->isEnabled()) {
            $composed = $this->gemini->composeParentReply(
                $question,
                $history,
                $snapshot,
                $siblings->pluck('name')->map(fn ($n): string => (string) $n)->values()->all(),
            );

            if (filled($composed)) {
                return [
                    'reply' => $composed,
                    'intent' => $intent->value,
                    'student_id' => (int) $targetStudent->id,
                    'student_name' => (string) $targetStudent->name,
                ];
            }
        }

        $reply = match ($intent) {
            AskCrmIntent::AttendanceToday => $this->attendanceTodayReply($targetStudent),
            AskCrmIntent::AttendanceMonth => $this->attendanceMonthReply($targetStudent),
            AskCrmIntent::FeePending => $this->isInstallmentQuestion($question)
                ? $this->feeInstallmentsReply(null, $targetStudent, $snapshot)
                : $this->feePendingReply(null, $targetStudent),
            AskCrmIntent::HomeworkWeek => $this->homeworkWeekReply($targetStudent, $snapshot),
            default => $this->parentOverviewReply($targetStudent, $snapshot),
        };

        return [
            'reply' => $reply,
            'intent' => $intent->value,
            'student_id' => (int) $targetStudent->id,
            'student_name' => (string) $targetStudent->name,
            'suggestions' => $this->smartSuggestions(null, $intent, $targetStudent, $question),
        ];
    }

    /**
     * @param  Collection<int, Student>  $siblings
     */
    protected function matchSiblingFromQuestion(Collection $siblings, string $question): ?Student
    {
        if ($siblings->count() <= 1 || $question === '') {
            return null;
        }

        $lower = mb_strtolower($question);

        foreach ($siblings as $sibling) {
            $full = mb_strtolower(trim((string) $sibling->name));
            $first = mb_strtolower(trim(explode(' ', (string) $sibling->name)[0] ?? ''));

            if (($full !== '' && str_contains($lower, $full)) || ($first !== '' && mb_strlen($first) >= 3 && preg_match('/\b'.preg_quote($first, '/').'\b/u', $lower) === 1)) {
                return $sibling;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $snapshot
     */
    protected function parentOverviewReply(Student $student, array $snapshot): string
    {
        $parts = [$this->studentIntro($student)];
        $att = $snapshot['attendance']['summary'] ?? null;
        if (is_array($att) && isset($att['percentage'])) {
            $parts[] = 'Attendance: '.$att['percentage'].'% ('.$att['present_days'].'/'.$att['expected_days'].' days)';
        }

        $fees = $snapshot['fees'] ?? [];
        if (($fees['enabled'] ?? false) && isset($fees['pending'])) {
            $parts[] = 'Pending fees: ₹'.number_format((float) $fees['pending'], 2);
        }

        return implode("\n", $parts);
    }

    /**
     * Detect staff role & return tailored chatbot persona + starter chips.
     *
     * @return array{badge: string, greeting: string, starter_chips: list<string>}
     */
    public function rolePersona(User $user): array
    {
        $firstName = trim(explode(' ', (string) $user->name)[0] ?? '') ?: 'there';

        if ($user->hasRole(\App\Enums\RoleName::SuperAdmin->value)) {
            return [
                'badge' => 'Admin Mode',
                'greeting' => "Hi {$firstName}! I'm **TaskBook AI**.\nAsk about any student's attendance, fees, exam marks, homework, or open complaints/cases.",
                'starter_chips' => [
                    'Which class had most absentees today?',
                    'Attendance summary yesterday',
                    'Tell me about my tasks',
                    'Pending homework today',
                ],
            ];
        }

        if ($user->hasRole(\App\Enums\StaffJobRole::Teacher->value)) {
            return [
                'badge' => 'Teacher Mode',
                'greeting' => "Hi {$firstName}! I'm **TaskBook AI** (scoped to your assigned classes).\nAsk about today's absentees, homework status, exam marks, or report a student issue.",
                'starter_chips' => [
                    'Who is absent in my batch today?',
                    'Pending homework today',
                    'Batch attendance summary',
                ],
            ];
        }

        if ($user->hasRole(\App\Enums\StaffJobRole::Accountant->value)) {
            return [
                'badge' => 'Accounts Mode',
                'greeting' => "Hi {$firstName}! I'm **TaskBook AI**.\nAsk about any student's pending fee balance, installments, or recent receipts.",
                'starter_chips' => [
                    'Tell me about my tasks',
                    'How do I record a fee payment?',
                    'Batch attendance summary',
                ],
            ];
        }

        if ($user->hasRole(\App\Enums\StaffJobRole::Counsellor->value)) {
            return [
                'badge' => 'Counsellor Mode',
                'greeting' => "Hi {$firstName}! I'm **TaskBook AI**.\nAsk about your calling tasks, follow-ups, or student/lead profiles.",
                'starter_chips' => [
                    'Tell me about my tasks',
                    'How do I assign a batch?',
                    'Batch attendance summary',
                ],
            ];
        }

        return [
            'badge' => 'Staff Mode',
            'greeting' => "Hi {$firstName}! I'm **TaskBook AI**, scoped to your CRM permissions.\nAsk about your tasks or any student you have access to.",
            'starter_chips' => [
                'Tell me about my tasks',
                'Who is absent in my batch today?',
                'Pending homework today',
            ],
        ];
    }

    /**
     * Build contextual 1-click follow-up suggestions based on role + last intent + student.
     *
     * @return list<string>
     */
    public function smartSuggestions(?User $user, AskCrmIntent $intent, ?Student $student, string $question = ''): array
    {
        if (! $student) {
            return $user ? $this->rolePersona($user)['starter_chips'] : [
                'Attendance this month',
                'Pending homework',
                'Pending fees',
            ];
        }

        $name = trim(explode(' ', (string) $student->name)[0] ?? '') ?: (string) $student->name;
        $canViewFees = $user === null || CrmAccess::canViewFees($user);
        $chips = [];

        if (in_array($intent, [AskCrmIntent::AttendanceToday, AskCrmIntent::AttendanceMonth], true)) {
            $chips[] = "{$name} attendance yesterday";
            $chips[] = "{$name} attendance this month";
            $chips[] = "{$name} homework";
            if ($canViewFees) {
                $chips[] = "{$name} pending fees";
            }
        } elseif ($intent === AskCrmIntent::FeePending) {
            $chips[] = "{$name} installments";
            $chips[] = "{$name} attendance this month";
            $chips[] = "{$name} homework";
        } elseif ($intent === AskCrmIntent::HomeworkWeek) {
            $chips[] = "{$name} homework yesterday";
            $chips[] = "{$name} attendance today";
            if ($user !== null) {
                $chips[] = "{$name} whatsapp message for parent";
            }
        } else {
            $chips[] = "{$name} attendance today";
            $chips[] = "{$name} attendance yesterday";
            $chips[] = "{$name} homework";
            if ($canViewFees) {
                $chips[] = "{$name} pending fees";
            }
        }

        if ($user !== null && ! $this->isCaseQuestion($question)) {
            $chips[] = "Report a complaint for {$name}";
        }

        return array_values(array_unique(array_slice($chips, 0, 4)));
    }

    /**
     * @param  list<array{role: string, text: string}>  $history
     * @return array{reply: string, intent: string, student_id: ?int, student_name: ?string, clear_context: bool, suggestions: list<string>}|null
     */
    protected function tryToolAgentReply(User $user, string $question, array $history, ?Student $contextStudent): ?array
    {
        $runner = app(TaskBookAiToolRunner::class);
        $declarations = $runner->toolDeclarations($user);
        $persona = $this->rolePersona($user);
        $today = now()->toDateString();
        $yesterday = now()->subDay()->toDateString();
        $contextLine = $contextStudent
            ? "Current conversation student: {$contextStudent->name} (ID {$contextStudent->id})."
            : 'No student selected yet.';

        $systemPrompt = <<<PROMPT
You are TaskBook AI ({$persona['badge']}) inside a school/coaching CRM.
Today is {$today}. Yesterday was {$yesterday}. {$contextLine}

Rules:
- ALWAYS call the provided CRM tools to fetch real numbers, students, attendance, fees, homework, exams, cases, or leads. NEVER guess or invent data.
- When asked about a student for a specific date (e.g. yesterday or 15 Dec), pass `date` (YYYY-MM-DD) to `lookup_student`.
- Understand both English and Hinglish naturally.
- Format cleanly: use **bold** for key figures, names, and dates, and simple bullet points (`•`). NEVER wrap roll numbers, IDs, or dates in markdown backticks (`...`).
- If `lookup_student` returns `multiple: true`, list each matching student with their class, roll number, and father's name so the user can pick one.
- If a tool says access is restricted or no permission, explain politely.
PROMPT;

        $activeStudentId = $contextStudent?->id;
        $activeStudentName = $contextStudent?->name;

        $reply = $this->gemini->runWithTools(
            $systemPrompt,
            $question,
            $history,
            $declarations,
            function (string $fnName, array $args) use ($runner, $user, &$activeStudentId, &$activeStudentName): array {
                $res = $runner->execute($user, $fnName, $args);

                if ($fnName === 'lookup_student' && ($res['found'] ?? false)) {
                    $activeStudentId = (int) data_get($res, 'snapshot.student.id', $activeStudentId);
                    $activeStudentName = (string) data_get($res, 'snapshot.student.name', $activeStudentName);
                }

                return $res;
            },
            $user,
            $contextStudent,
        );

        if ($reply === null) {
            return null;
        }

        $trimmed = trim($reply);
        if (str_starts_with($trimmed, '{')) {
            $maybeJson = json_decode($trimmed, true);
            if (is_array($maybeJson) && isset($maybeJson['intent'])) {
                return null;
            }
        }

        $activeStudent = $activeStudentId ? Student::query()->find($activeStudentId) : null;

        return $this->result(
            AskCrmIntent::StudentProfile,
            $trimmed,
            $activeStudentId,
            $activeStudentName,
            suggestions: $this->smartSuggestions($user, AskCrmIntent::StudentProfile, $activeStudent, $question),
        );
    }

    /**
     * @param  array{date: string, total_batches: int, classes: list<array{batch_id: int, name: string, present: int, absent: int, leave: int}>}  $summary
     */
    protected function schoolAttendanceSummaryReply(array $summary, string $date): string
    {
        $dateLabel = Carbon::parse($date)->format('d M Y');
        $classes = $summary['classes'] ?? [];

        if ($classes === []) {
            return "No active classes found for **{$dateLabel}**.";
        }

        $withAbsent = array_values(array_filter($classes, fn (array $c): bool => $c['absent'] > 0));

        if ($withAbsent === []) {
            $totalMarked = collect($classes)->sum(fn (array $c): int => $c['present'] + $c['absent'] + $c['leave']);

            return $totalMarked > 0
                ? "Good news — **0 students were marked absent** on **{$dateLabel}** across ".count($classes).' active classes.'
                : "No attendance marks were recorded on **{$dateLabel}** across ".count($classes).' active classes.';
        }

        $top = $withAbsent[0];
        $lines = [
            "**{$top['name']}** had the most absentees on **{$dateLabel}** (**{$top['absent']}** absent, {$top['present']} present).",
            '',
            'Top classes by absentees:',
        ];

        foreach (array_slice($withAbsent, 0, 5) as $row) {
            $lines[] = "• **{$row['name']}**: {$row['absent']} absent · {$row['present']} present".($row['leave'] > 0 ? " · {$row['leave']} leave" : '');
        }

        return implode("\n", $lines);
    }

    /**
     * @return array{reply: string, intent: string, student_id: ?int, student_name: ?string, clear_context: bool, suggestions: list<string>}
     */
    protected function result(
        AskCrmIntent $intent,
        string $reply,
        ?int $studentId = null,
        ?string $studentName = null,
        bool $clearContext = false,
        array $suggestions = [],
    ): array {
        if ($suggestions === [] && $studentId !== null) {
            $student = Student::query()->find($studentId);
            $suggestions = $this->smartSuggestions(auth()->user(), $intent, $student);
        }

        return [
            'reply' => $reply,
            'intent' => $intent->value,
            'student_id' => $studentId,
            'student_name' => $studentName,
            'clear_context' => $clearContext,
            'suggestions' => $suggestions,
        ];
    }
}
