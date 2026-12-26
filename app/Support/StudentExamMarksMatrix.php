<?php

namespace App\Support;

use App\Models\ActivityAttendance;
use App\Models\ActivitySession;
use App\Models\ActivityType;
use App\Models\Student;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class StudentExamMarksMatrix
{
    /**
     * @param  Collection<int, ActivityAttendance>  $records
     * @return array{
     *     subjects: list<string>,
     *     rows: list<array{
     *         label: string,
     *         date: ?\Illuminate\Support\Carbon,
     *         batch: ?string,
     *         scores: array<string, array{marks: ?float, max: ?float, display: string}>
     *     }>
     * }
     */
    public static function fromRecords(Collection $records): array
    {
        /** @var array<string, array<string, mixed>> $grouped */
        $grouped = [];
        /** @var array<string, true> $subjectSet */
        $subjectSet = [];

        foreach ($records as $record) {
            $session = $record->attendable;

            if (! $session instanceof ActivitySession) {
                continue;
            }

            $subject = self::subjectForSession($session);
            $subjectSet[$subject] = true;
            $groupKey = self::groupKeyForSession($session);
            $testLabel = self::testLabelForSession($session);

            if (! isset($grouped[$groupKey])) {
                $grouped[$groupKey] = [
                    'label' => $testLabel,
                    'date' => $session->session_date,
                    'batch' => $session->batch?->name,
                    'sort_date' => $session->session_date?->format('Y-m-d') ?? '',
                    'scores' => [],
                ];
            }

            $maxMarks = filled($session->metadataValue('max_marks'))
                ? (float) $session->metadataValue('max_marks')
                : null;

            $marks = $record->marks_obtained !== null ? (float) $record->marks_obtained : null;

            $grouped[$groupKey]['scores'][$subject] = self::preferSubjectScore(
                $grouped[$groupKey]['scores'][$subject] ?? null,
                [
                    'marks' => $marks,
                    'max' => $maxMarks,
                    'display' => self::formatMarks($marks, $maxMarks, $record->grade),
                ],
            );
        }

        $subjects = array_keys($subjectSet);
        usort($subjects, fn (string $a, string $b): int => strnatcasecmp($a, $b));

        $rows = collect($grouped)
            ->sortByDesc('sort_date')
            ->values()
            ->map(function (array $row) use ($subjects): array {
                $scores = [];
                $totalMarks = 0.0;
                $totalMax = 0.0;
                $hasMarks = false;

                foreach ($subjects as $subject) {
                    $cell = $row['scores'][$subject] ?? [
                        'marks' => null,
                        'max' => null,
                        'display' => '—',
                    ];
                    $scores[$subject] = $cell;

                    if ($cell['marks'] !== null) {
                        $hasMarks = true;
                        $totalMarks += (float) $cell['marks'];

                        if ($cell['max'] !== null && (float) $cell['max'] > 0) {
                            $totalMax += (float) $cell['max'];
                        }
                    }
                }

                $percentage = $hasMarks && $totalMax > 0
                    ? round(($totalMarks / $totalMax) * 100, 2)
                    : null;

                return [
                    'label' => $row['label'],
                    'date' => $row['date'],
                    'batch' => $row['batch'],
                    'scores' => $scores,
                    'total' => [
                        'marks' => $hasMarks ? $totalMarks : null,
                        'max' => $totalMax > 0 ? $totalMax : null,
                        'percentage' => $percentage,
                        'display' => self::formatTotal($totalMarks, $totalMax, $percentage, $hasMarks),
                    ],
                ];
            })
            ->all();

        return [
            'subjects' => $subjects,
            'rows' => $rows,
        ];
    }

    /**
     * Class exams for this student: every test on their section, marks if they appeared, blank if not.
     *
     * @return array{
     *     subjects: list<string>,
     *     rows: list<array<string, mixed>>
     * }
     */
    public static function forStudent(Student $student, ?int $activityTypeId = null): array
    {
        $student->loadMissing('activeBatchStudent');

        $batchId = $student->activeBatchStudent?->batch_id;

        if (! $batchId) {
            return [
                'subjects' => [],
                'rows' => [],
            ];
        }

        $query = ActivitySession::query()
            ->with('batch')
            ->where('batch_id', $batchId)
            ->where('session_date', '>=', Carbon::now()->subMonths(ExamTestGroupMatrix::RECENT_MONTHS)->toDateString())
            ->orderByDesc('session_date')
            ->orderByDesc('id');

        $scoringTypeIds = ActivityType::scoringTypeIds();

        if ($activityTypeId) {
            $query->where('activity_type_id', $activityTypeId);
        } elseif ($scoringTypeIds !== []) {
            $query->whereIn('activity_type_id', $scoringTypeIds);
        }

        $sessions = $query->get();

        if ($sessions->isEmpty()) {
            return [
                'subjects' => [],
                'rows' => [],
            ];
        }

        $attendances = ActivityAttendance::query()
            ->where('student_id', $student->id)
            ->where('attendable_type', (new ActivitySession)->getMorphClass())
            ->whereIn('attendable_id', $sessions->pluck('id')->all())
            ->get()
            ->keyBy('attendable_id');

        /** @var array<string, array<string, mixed>> $grouped */
        $grouped = [];
        /** @var array<string, true> $subjectSet */
        $subjectSet = [];

        foreach ($sessions as $session) {
            $subject = self::subjectForSession($session);
            $subjectSet[$subject] = true;
            $groupKey = self::groupKeyForSession($session);

            if (! isset($grouped[$groupKey])) {
                $grouped[$groupKey] = [
                    'group_key' => $groupKey,
                    'label' => self::testLabelForSession($session),
                    'date' => $session->session_date,
                    'batch' => $session->batch?->name,
                    'sort_date' => $session->session_date?->format('Y-m-d') ?? '',
                    'exam_subjects' => [],
                    'session_ids' => [],
                    'scores' => [],
                ];
            }

            $maxMarks = filled($session->metadataValue('max_marks'))
                ? (float) $session->metadataValue('max_marks')
                : null;
            $record = $attendances->get($session->id);
            $marks = $record?->marks_obtained !== null ? (float) $record->marks_obtained : null;
            $grade = $record?->grade;

            $grouped[$groupKey]['exam_subjects'][$subject] = true;
            $grouped[$groupKey]['session_ids'][$subject] = $session->id;
            $grouped[$groupKey]['scores'][$subject] = self::preferSubjectScore(
                $grouped[$groupKey]['scores'][$subject] ?? null,
                [
                    'marks' => $marks,
                    'max' => $maxMarks,
                    'appeared' => $marks !== null,
                    'display' => $marks !== null
                        ? self::formatMarks($marks, $maxMarks, $grade)
                        : '',
                ],
            );
        }

        $subjects = array_keys($subjectSet);
        usort($subjects, fn (string $a, string $b): int => strnatcasecmp($a, $b));

        $rows = collect($grouped)
            ->sortByDesc('sort_date')
            ->values()
            ->map(function (array $row): array {
                $examSubjects = array_keys($row['exam_subjects']);
                usort($examSubjects, fn (string $a, string $b): int => strnatcasecmp($a, $b));

                $scores = [];
                $totalMarks = 0.0;
                $totalMax = 0.0;
                $hasMarks = false;

                foreach ($examSubjects as $subject) {
                    $cell = $row['scores'][$subject];
                    $scores[$subject] = $cell;

                    if ($cell['marks'] !== null) {
                        $hasMarks = true;
                        $totalMarks += (float) $cell['marks'];

                        if ($cell['max'] !== null && (float) $cell['max'] > 0) {
                            $totalMax += (float) $cell['max'];
                        }
                    }
                }

                $percentage = $hasMarks && $totalMax > 0
                    ? round(($totalMarks / $totalMax) * 100, 2)
                    : null;

                return [
                    'group_key' => $row['group_key'],
                    'label' => $row['label'],
                    'date' => $row['date'],
                    'batch' => $row['batch'],
                    'exam_subjects' => $examSubjects,
                    'appeared' => $hasMarks,
                    'marks_locked' => PublishedResultsGate::marksAreLocked((string) $row['group_key']),
                    'scores' => $scores,
                    'total' => [
                        'marks' => $hasMarks ? $totalMarks : null,
                        'max' => $hasMarks && $totalMax > 0 ? $totalMax : null,
                        'percentage' => $percentage,
                        'display' => self::formatTotal($totalMarks, $totalMax, $percentage, $hasMarks),
                    ],
                ];
            })
            ->all();

        return [
            'subjects' => $subjects,
            'rows' => $rows,
        ];
    }

    /**
     * How many class tests this student has marks for (one test, not one paper).
     */
    public static function appearedTestCountForStudent(Student $student, int $activityTypeId): int
    {
        return collect(self::forStudent($student, $activityTypeId)['rows'] ?? [])
            ->where('appeared', true)
            ->count();
    }

    public static function rawSubjectForSession(ActivitySession $session): string
    {
        $subject = trim((string) ($session->metadataValue('subject') ?? ''));

        if ($subject !== '') {
            return $subject;
        }

        $title = trim($session->title);

        if (str_contains($title, ' — ')) {
            return trim(Str::afterLast($title, ' — '));
        }

        return 'Subject';
    }

    public static function subjectForSession(ActivitySession $session): string
    {
        return ExamSubjectCatalog::canonicalDisplayName(self::rawSubjectForSession($session));
    }

    public static function testLabelForSession(ActivitySession $session): string
    {
        $testName = trim((string) ($session->metadataValue('test_name') ?? ''));

        if ($testName !== '') {
            return $testName;
        }

        $title = trim($session->title);
        $raw = self::rawSubjectForSession($session);

        foreach (array_unique([$raw, ExamSubjectCatalog::canonicalDisplayName($raw)]) as $subject) {
            $suffix = ' — '.$subject;

            if ($subject !== 'Subject' && str_ends_with($title, $suffix)) {
                return trim(Str::beforeLast($title, $suffix));
            }
        }

        return $title;
    }

    public static function groupKeyForSession(ActivitySession $session): string
    {
        $testKey = trim((string) ($session->metadataValue('test_key') ?? ''));

        if ($testKey !== '') {
            return $testKey;
        }

        return implode('|', [
            (string) $session->activity_type_id,
            (string) $session->batch_id,
            $session->session_date?->format('Y-m-d') ?? '',
            self::testLabelForSession($session),
        ]);
    }

    /**
     * When Maths and Mathematics (or other aliases) are stored as two sheets,
     * keep the score that actually has marks. Never overwrite a real mark with blank.
     *
     * @param  array{marks: ?float, max: ?float, display: string, appeared?: bool}|null  $existing
     * @param  array{marks: ?float, max: ?float, display: string, appeared?: bool}  $incoming
     * @return array{marks: ?float, max: ?float, display: string, appeared?: bool}
     */
    public static function preferSubjectScore(?array $existing, array $incoming): array
    {
        if ($existing === null) {
            return $incoming;
        }

        $existingHasMarks = $existing['marks'] !== null;
        $incomingHasMarks = $incoming['marks'] !== null;

        if ($incomingHasMarks && ! $existingHasMarks) {
            return $incoming;
        }

        if ($existingHasMarks && ! $incomingHasMarks) {
            return $existing;
        }

        if (! $existingHasMarks && ! $incomingHasMarks && ! filled($existing['max'] ?? null) && filled($incoming['max'] ?? null)) {
            return $incoming;
        }

        return $existing;
    }

    public static function formatMarks(?float $marks, ?float $maxMarks, ?string $grade, string $empty = '—'): string
    {
        if ($marks !== null) {
            $formatted = rtrim(rtrim(number_format($marks, 2), '0'), '.');

            if ($maxMarks !== null && $maxMarks > 0) {
                $maxFormatted = rtrim(rtrim(number_format($maxMarks, 2), '0'), '.');

                return "{$formatted} / {$maxFormatted}";
            }

            return $formatted;
        }

        return filled($grade) ? $grade : $empty;
    }

    public static function formatMaxLabel(mixed $max): string
    {
        if ($max === null || $max === '' || is_array($max)) {
            return '';
        }

        return rtrim(rtrim(number_format((float) $max, 2), '0'), '.');
    }

    public static function formatDateLabel(mixed $date, string $pattern = 'd M Y'): string
    {
        if ($date instanceof \DateTimeInterface) {
            return $date->format($pattern);
        }

        if (! filled($date) || is_array($date)) {
            return '—';
        }

        try {
            return Carbon::parse((string) $date)->format($pattern);
        } catch (\Throwable) {
            return (string) $date;
        }
    }

    public static function dateForUrl(mixed $date): ?string
    {
        if ($date instanceof \DateTimeInterface) {
            return $date->format('Y-m-d');
        }

        if (! filled($date) || is_array($date)) {
            return null;
        }

        try {
            return Carbon::parse((string) $date)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{marks: ?float, max: ?float, display: string}
     */
    public static function sheetCell(array $row, string $subject): array
    {
        $cell = $row['cells'][$subject] ?? null;

        if (! is_array($cell)) {
            $display = $row['scores'][$subject] ?? 'Absent';

            return [
                'marks' => null,
                'max' => null,
                'display' => is_array($display) ? (string) ($display['display'] ?? 'Absent') : (string) $display,
            ];
        }

        $display = $cell['display'] ?? $row['scores'][$subject] ?? 'Absent';

        return [
            'marks' => isset($cell['marks']) && $cell['marks'] !== '' ? (float) $cell['marks'] : null,
            'max' => isset($cell['max']) && $cell['max'] !== '' ? (float) $cell['max'] : null,
            'has_practical' => ! empty($cell['has_practical']),
            'theory_max' => isset($cell['theory_max']) && $cell['theory_max'] !== '' ? (float) $cell['theory_max'] : null,
            'practical_max' => isset($cell['practical_max']) && $cell['practical_max'] !== '' ? (float) $cell['practical_max'] : null,
            'theory_marks' => isset($cell['theory_marks']) && $cell['theory_marks'] !== '' ? (float) $cell['theory_marks'] : null,
            'practical_marks' => isset($cell['practical_marks']) && $cell['practical_marks'] !== '' ? (float) $cell['practical_marks'] : null,
            'display' => is_array($display) ? (string) ($display['display'] ?? 'Absent') : (string) $display,
        ];
    }

    /**
     * Lowest allowed obtained marks for a paper (penalty). Same magnitude as max, opposite sign.
     */
    public static function obtainedFloor(?float $maxMarks): ?float
    {
        if ($maxMarks === null || $maxMarks <= 0) {
            return null;
        }

        return round(-1 * $maxMarks, 2);
    }

    public static function obtainedRangeError(float $marks, ?float $maxMarks): ?string
    {
        if ($maxMarks === null) {
            return null;
        }

        if ($marks > $maxMarks) {
            return 'cannot exceed max marks ('.$maxMarks.').';
        }

        $floor = self::obtainedFloor($maxMarks);

        if ($floor !== null && $marks < $floor) {
            return 'cannot be below '.$floor.'.';
        }

        return null;
    }

    public static function percentage(?float $marks, ?float $maxMarks): ?float
    {
        if ($marks === null || $maxMarks === null || $maxMarks <= 0) {
            return null;
        }

        return round(($marks / $maxMarks) * 100, 2);
    }

    public static function formatPercentage(?float $marks, ?float $maxMarks): string
    {
        $percentage = self::percentage($marks, $maxMarks);

        if ($percentage === null) {
            return '—';
        }

        return rtrim(rtrim(number_format($percentage, 2), '0'), '.').'%';
    }

    public static function formatTotal(float $totalMarks, float $totalMax, ?float $percentage, bool $hasMarks): string
    {
        if (! $hasMarks) {
            return '—';
        }

        $marksFormatted = rtrim(rtrim(number_format($totalMarks, 2), '0'), '.');

        if ($totalMax <= 0) {
            return $marksFormatted;
        }

        $maxFormatted = rtrim(rtrim(number_format($totalMax, 2), '0'), '.');

        if ($percentage !== null) {
            $percentFormatted = rtrim(rtrim(number_format($percentage, 2), '0'), '.');

            return "{$marksFormatted} / {$maxFormatted} ({$percentFormatted}%)";
        }

        return "{$marksFormatted} / {$maxFormatted}";
    }
}
