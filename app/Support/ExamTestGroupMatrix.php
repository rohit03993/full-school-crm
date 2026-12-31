<?php

namespace App\Support;

use App\Models\ActivitySession;
use App\Models\ActivityType;
use App\Models\BatchStudent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class ExamTestGroupMatrix
{
    public const RECENT_MONTHS = 24;
    /**
     * @return array{
     *     subjects: list<string>,
     *     rows: list<array{
     *         group_key: string,
     *         test_key: ?string,
     *         label: string,
     *         date: ?\Illuminate\Support\Carbon,
     *         batch: ?string,
     *         batch_id: ?int,
     *         type: ?string,
     *         activity_type_id: ?int,
     *         tracks_marks: bool,
     *         session_id: ?int,
     *         present_count: int,
     *         student_count: int,
     *         subject_names: list<string>,
     *         subjects: array<string, array{marks_count: int, session_id: int, max_marks: mixed, present_count: int}>
     *     }>
     * }
     */
    /**
     * @param  array{batch_ids: list<int>, subject_ids: list<int>, subject_names: list<string>}|null  $subjectScope
     */
    public static function build(?int $batchId = null, ?int $activityTypeId = null, ?array $subjectScope = null): array
    {
        $query = ActivitySession::query()
            ->with(['activityType', 'batch'])
            ->withCount([
                'activityAttendances as marks_count' => fn (Builder $query): Builder => $query->whereNotNull('marks_obtained'),
                'activityAttendances as present_count' => fn (Builder $query): Builder => $query->where('is_present', true),
            ])
            ->where('session_date', '>=', Carbon::now()->subMonths(self::RECENT_MONTHS)->toDateString())
            ->orderByDesc('session_date')
            ->orderByDesc('id');

        if ($batchId) {
            $query->where('batch_id', $batchId);
        }

        if ($activityTypeId) {
            $query->where('activity_type_id', $activityTypeId);
        }

        self::constrainToSubjectScope($query, $subjectScope);

        $scoringTypeIds = ActivityType::scoringTypeIds();

        if ($scoringTypeIds !== []) {
            $query->whereIn('activity_type_id', $scoringTypeIds);
        }

        /** @var array<string, array<string, mixed>> $grouped */
        $grouped = [];
        /** @var array<string, true> $subjectSet */
        $subjectSet = [];

        foreach ($query->get() as $session) {
            $subject = StudentExamMarksMatrix::subjectForSession($session);
            $subjectSet[$subject] = true;
            $groupKey = StudentExamMarksMatrix::groupKeyForSession($session);

            if (! isset($grouped[$groupKey])) {
                $grouped[$groupKey] = [
                    'group_key' => $groupKey,
                    'test_key' => filled($session->metadataValue('test_key'))
                        ? (string) $session->metadataValue('test_key')
                        : null,
                    'label' => StudentExamMarksMatrix::testLabelForSession($session),
                    'date' => $session->session_date,
                    'batch' => $session->batch?->name,
                    'batch_names' => array_filter([$session->batch?->name => $session->batch?->name]),
                    'batch_id' => $session->batch_id,
                    'type' => $session->activityType?->name,
                    'activity_type_id' => $session->activity_type_id,
                    'tracks_marks' => (bool) $session->activityType?->supportsScoring(),
                    'session_id' => $session->id,
                    'present_count' => (int) $session->present_count,
                    'sort_date' => $session->session_date?->format('Y-m-d') ?? '',
                    'subjects' => [],
                ];
            }

            if (filled($session->batch?->name)) {
                $grouped[$groupKey]['batch_names'][$session->batch->name] = $session->batch->name;
            }

            $existingSubject = $grouped[$groupKey]['subjects'][$subject] ?? null;
            $batchKey = (int) ($session->batch_id ?? 0);
            $marksCount = (int) $session->marks_count;
            $presentCount = (int) $session->present_count;

            $marksByBatch = $existingSubject['marks_by_batch'] ?? [];
            $presentByBatch = $existingSubject['present_by_batch'] ?? [];
            $marksByBatch[$batchKey] = max((int) ($marksByBatch[$batchKey] ?? 0), $marksCount);
            $presentByBatch[$batchKey] = max((int) ($presentByBatch[$batchKey] ?? 0), $presentCount);

            $totalMarksCount = array_sum($marksByBatch);
            $totalPresentCount = array_sum($presentByBatch);

            $useThisSession = $existingSubject === null
                || $marksCount > (int) ($existingSubject['max_session_marks_count'] ?? -1)
                || ! filled($existingSubject['max_marks']);

            $grouped[$groupKey]['subjects'][$subject] = [
                'marks_count' => $totalMarksCount,
                'present_count' => $totalPresentCount,
                'marks_by_batch' => $marksByBatch,
                'present_by_batch' => $presentByBatch,
                'max_session_marks_count' => max($marksCount, (int) ($existingSubject['max_session_marks_count'] ?? 0)),
                'session_id' => $useThisSession ? $session->id : $existingSubject['session_id'],
                'max_marks' => $useThisSession
                    ? $session->metadataValue('max_marks')
                    : $existingSubject['max_marks'],
            ];

            if (! $grouped[$groupKey]['tracks_marks']) {
                $grouped[$groupKey]['present_count'] = max(
                    (int) $grouped[$groupKey]['present_count'],
                    (int) $session->present_count,
                );
            }
        }

        $subjects = array_keys($subjectSet);
        usort($subjects, fn (string $a, string $b): int => strnatcasecmp($a, $b));

        $rows = collect($grouped)
            ->sortByDesc('sort_date')
            ->values()
            ->map(function (array $row): array {
                $subjectCells = $row['subjects'];
                uksort($subjectCells, fn (string $a, string $b): int => strnatcasecmp($a, $b));

                $batchNames = array_values($row['batch_names'] ?? []);

                if (count($batchNames) > 1) {
                    $row['batch'] = implode(', ', array_slice($batchNames, 0, 2))
                        .(count($batchNames) > 2 ? ' +'.(count($batchNames) - 2) : '');
                }

                unset($row['batch_names']);

                $row['subjects'] = $subjectCells;
                $row['subject_names'] = array_keys($subjectCells);
                $row['student_count'] = (int) collect($subjectCells)->max('marks_count');
                $row['session_id'] ??= collect($subjectCells)
                    ->pluck('session_id')
                    ->filter()
                    ->first();

                return $row;
            })
            ->all();

        return [
            'subjects' => $subjects,
            'rows' => $rows,
        ];
    }

    /**
     * A teacher only keeps sessions for a class and subject assigned to them.
     * null leaves the full coaching list.
     *
     * @param  Builder<ActivitySession>  $query
     * @param  array{batch_ids: list<int>, subject_ids: list<int>, subject_names: list<string>}|null  $subjectScope
     */
    private static function constrainToSubjectScope(Builder $query, ?array $subjectScope): void
    {
        if ($subjectScope === null) {
            return;
        }

        $batchIds = $subjectScope['batch_ids'];
        $subjectIds = $subjectScope['subject_ids'];
        $names = $subjectScope['subject_names'];

        if ($batchIds === [] || ($subjectIds === [] && $names === [])) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->whereIn('batch_id', $batchIds);
        $query->where(function (Builder $inner) use ($subjectIds, $names): void {
            $applied = false;

            foreach ($subjectIds as $subjectId) {
                $method = $applied ? 'orWhere' : 'where';
                $inner->{$method}(function (Builder $match) use ($subjectId): void {
                    $match->where('metadata->course_subject_id', $subjectId)
                        ->orWhere('metadata->course_subject_id', (string) $subjectId);
                });
                $applied = true;
            }

            foreach ($names as $name) {
                $method = $applied ? 'orWhere' : 'where';
                $inner->{$method}('metadata->subject', $name);
                $applied = true;
            }
        });
    }

    /**
     * Batch mark sheet: students as rows, subjects as columns for one test group.
     *
     * @return array{
     *     test_label: string,
     *     batch: ?string,
     *     date: ?string,
     *     subjects: list<string>,
     *     subject_max: array<string, float|null>,
     *     rows: list<array{
     *         student_id: int,
     *         roll_number: string,
     *         student_name: string,
     *         scores: array<string, string>,
     *         cells: array<string, array{marks: ?float, max: ?float, display: string}>
     *     }>
     * }|null
     *
     * @param  array{batch_ids: list<int>, subject_ids: list<int>, subject_names: list<string>}|null  $subjectScope
     */
    public static function markSheetForGroup(string $groupKey, ?array $subjectScope = null): ?array
    {
        $query = ActivitySession::query()
            ->with(['batch', 'activityAttendances.student.activeEnrollment']);

        if (! str_contains($groupKey, '|')) {
            $query->where('metadata->test_key', $groupKey);
        } else {
            $parts = explode('|', $groupKey, 4);

            if (count($parts) === 4) {
                [$activityTypeId, $batchId, $date, $testLabel] = $parts;
                $query
                    ->where('activity_type_id', (int) $activityTypeId)
                    ->where('batch_id', (int) $batchId)
                    ->whereDate('session_date', $date)
                    ->where('metadata->test_name', $testLabel);
            }
        }

        self::constrainToSubjectScope($query, $subjectScope);

        $sessions = $query->get()->values();

        if ($sessions->isEmpty()) {
            return null;
        }

        $first = $sessions->first();
        $subjects = [];
        /** @var array<string, float|null> $subjectMax */
        $subjectMax = [];
        /** @var array<string, array{has_practical: bool, theory_max: ?float, practical_max: ?float}> $subjectMeta */
        $subjectMeta = [];
        /** @var array<int, array{student_id: int, roll_number: string, student_name: string, scores: array<string, string>, cells: array<string, array{marks: ?float, max: ?float, display: string}>}> $studentRows */
        $studentRows = [];

        $batchIds = $sessions->pluck('batch_id')->filter()->unique()->values()->all();

        if ($batchIds !== []) {
            $batchStudents = BatchStudent::query()
                ->whereIn('batch_id', $batchIds)
                ->where('is_active', true)
                ->with(['student.activeEnrollment'])
                ->get();

            foreach ($batchStudents as $batchStudent) {
                $student = $batchStudent->student;

                if (! $student) {
                    continue;
                }

                $studentRows[$student->id] = [
                    'student_id' => $student->id,
                    'roll_number' => (string) ($student->activeEnrollment?->enrollment_number ?? "\u{2014}"),
                    'student_name' => (string) $student->name,
                    'scores' => [],
                    'cells' => [],
                ];
            }
        }

        foreach ($sessions as $session) {
            $subject = StudentExamMarksMatrix::subjectForSession($session);
            $subjects[$subject] = true;
            $sessionMax = filled($session->metadataValue('max_marks'))
                ? (float) $session->metadataValue('max_marks')
                : null;

            if (! array_key_exists($subject, $subjectMax) || ($subjectMax[$subject] === null && $sessionMax !== null)) {
                $subjectMax[$subject] = $sessionMax;
            }

            $hasPractical = (bool) $session->metadataValue('has_practical');
            $theoryMax = filled($session->metadataValue('theory_max_marks'))
                ? (float) $session->metadataValue('theory_max_marks')
                : null;
            $practicalMax = filled($session->metadataValue('practical_max_marks'))
                ? (float) $session->metadataValue('practical_max_marks')
                : null;

            if (! $hasPractical && filled($session->metadataValue('exam_window_id')) && filled($session->metadataValue('course_subject_id'))) {
                $ews = \App\Models\ExamWindowSubject::query()
                    ->where('exam_window_id', (int) $session->metadataValue('exam_window_id'))
                    ->where('course_subject_id', (int) $session->metadataValue('course_subject_id'))
                    ->first();
                if ($ews && $ews->has_practical) {
                    $hasPractical = true;
                    $theoryMax = $ews->theory_max_marks !== null ? (float) $ews->theory_max_marks : null;
                    $practicalMax = $ews->practical_max_marks !== null ? (float) $ews->practical_max_marks : null;
                    $sessionMax = $ews->max_marks !== null ? (float) $ews->max_marks : $sessionMax;
                }
            }

            if (! array_key_exists($subject, $subjectMeta) || $hasPractical) {
                $subjectMeta[$subject] = [
                    'has_practical' => $hasPractical,
                    'theory_max' => $theoryMax,
                    'practical_max' => $practicalMax,
                ];
            }

            foreach ($session->activityAttendances as $attendance) {
                $student = $attendance->student;

                if (! $student) {
                    continue;
                }

                $studentId = $student->id;

                if (! isset($studentRows[$studentId])) {
                    $studentRows[$studentId] = [
                        'student_id' => $studentId,
                        'roll_number' => (string) ($student->activeEnrollment?->enrollment_number ?? "\u{2014}"),
                        'student_name' => (string) $student->name,
                        'scores' => [],
                        'cells' => [],
                    ];
                }

                $maxMarks = $sessionMax;
                $marks = $attendance->marks_obtained !== null ? (float) $attendance->marks_obtained : null;
                $theoryMarks = $attendance->theory_marks !== null ? (float) $attendance->theory_marks : null;
                $practicalMarks = $attendance->practical_marks !== null ? (float) $attendance->practical_marks : null;
                $display = StudentExamMarksMatrix::formatMarks(
                    $marks,
                    $maxMarks,
                    $attendance->grade,
                    'Absent',
                );
                if ($hasPractical && $marks !== null && ($theoryMarks !== null || $practicalMarks !== null)) {
                    $display .= ' (Th '.($theoryMarks ?? 0).' + Pr '.($practicalMarks ?? 0).')';
                }
                $existingCell = $studentRows[$studentId]['cells'][$subject] ?? null;

                if ($existingCell === null || (($existingCell['marks'] ?? null) === null && $marks !== null)) {
                    $studentRows[$studentId]['cells'][$subject] = [
                        'marks' => $marks,
                        'max' => $maxMarks,
                        'theory_marks' => $theoryMarks,
                        'practical_marks' => $practicalMarks,
                        'has_practical' => $hasPractical,
                        'theory_max' => $theoryMax,
                        'practical_max' => $practicalMax,
                        'display' => $display,
                    ];
                    $studentRows[$studentId]['scores'][$subject] = $display;
                }
            }
        }

        $subjectList = array_keys($subjects);
        usort($subjectList, fn (string $a, string $b): int => strnatcasecmp($a, $b));

        $rows = collect($studentRows)
            ->sortBy('roll_number')
            ->values()
            ->map(function (array $row) use ($subjectList, $subjectMax, $subjectMeta): array {
                foreach ($subjectList as $subject) {
                    $meta = $subjectMeta[$subject] ?? ['has_practical' => false, 'theory_max' => null, 'practical_max' => null];
                    $row['cells'][$subject] ??= [
                        'marks' => null,
                        'max' => $subjectMax[$subject] ?? null,
                        'theory_marks' => null,
                        'practical_marks' => null,
                        'has_practical' => $meta['has_practical'],
                        'theory_max' => $meta['theory_max'],
                        'practical_max' => $meta['practical_max'],
                        'display' => 'Absent',
                    ];
                    $row['scores'][$subject] = $row['cells'][$subject]['display'];
                }

                return $row;
            })
            ->all();

        $batchLabel = $sessions
            ->map(fn (ActivitySession $session): ?string => $session->batch?->name)
            ->filter()
            ->unique()
            ->values()
            ->implode(', ');

        return [
            'test_label' => StudentExamMarksMatrix::testLabelForSession($first),
            'batch' => $batchLabel !== '' ? $batchLabel : $first->batch?->name,
            'batch_id' => $first->batch_id,
            'activity_type_id' => $first->activity_type_id,
            'date' => $first->session_date?->toDateString(),
            'subjects' => $subjectList,
            'subject_max' => $subjectMax,
            'subject_meta' => $subjectMeta,
            'rows' => $rows,
        ];
    }
}
