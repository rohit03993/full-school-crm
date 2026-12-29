<?php

namespace App\Services;

use App\Models\ActivitySession;
use App\Models\ActivityType;
use App\Models\BatchStudent;
use App\Models\Enrollment;
use App\Models\User;
use App\Support\ExamSubjectCatalog;
use App\Support\PublishedResultsGate;
use App\Support\StudentExamMarksMatrix;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class ActivityMarksBulkImportService
{
    public function __construct(
        protected ActivityAttendanceService $attendance,
        protected AuditService $audit,
    ) {}

    public function buildTestKey(string $testName, string $sessionDate, ?int $batchId = null): string
    {
        $base = Str::slug($testName).'-'.Carbon::parse($sessionDate)->format('Y-m-d');

        return $batchId !== null ? "{$base}-b{$batchId}" : $base;
    }

    /**
     * @param  list<string|null>  $headers
     * @param  list<list<string|null>>  $rows
     * @param  array{roll_column: int|null, subject_columns: list<int>}  $mapping
     * @param  array<int, float|int|string>  $subjectMaxMarksByColumn
     * @param  array<int, string>  $subjectLabelsByColumn
     * @return array{
     *     rows: list<array<string, mixed>>,
     *     subjects: list<string>,
     *     subject_max_marks: array<string, float>,
     *     batches: list<array{id: int, name: string, count: int}>,
     *     ready_count: int,
     *     error_count: int
     * }
     */
    public function buildPreview(
        array $headers,
        array $rows,
        array $mapping,
        ?int $academicSessionId = null,
        ?int $batchId = null,
        float $defaultMaxMarks = 100,
        array $subjectMaxMarksByColumn = [],
        array $subjectLabelsByColumn = [],
    ): array {
        $subjectLabels = $this->subjectLabels($headers, $mapping['subject_columns'] ?? [], $subjectLabelsByColumn);
        $columnParts = [];
        $baseSubjects = [];
        $subjectPracticalMeta = [];

        foreach ($mapping['subject_columns'] ?? [] as $colIdx) {
            $rawLabel = $subjectLabels[$colIdx] ?? ($headers[$colIdx] ?? 'Subject');
            $parsedPart = ExamSubjectCatalog::resolveLabelAndPart($rawLabel);
            $base = $parsedPart['subject'];
            $part = $parsedPart['part'];
            $columnParts[$colIdx] = $parsedPart;
            $baseSubjects[] = $base;

            $rawColMax = $subjectMaxMarksByColumn[$colIdx] ?? $subjectMaxMarksByColumn[(string) $colIdx] ?? null;
            $colMax = ($rawColMax !== null && $rawColMax !== '') ? (float) $rawColMax : $defaultMaxMarks;

            if ($part === 'theory' || $part === 'practical') {
                $subjectPracticalMeta[$base] ??= ['has_practical' => true, 'theory_max_marks' => null, 'practical_max_marks' => null];
                $subjectPracticalMeta[$base][$part === 'theory' ? 'theory_max_marks' : 'practical_max_marks'] = $colMax;
            }
        }

        $subjectMaxMarks = $this->resolvedSubjectMaxMarks(
            $headers,
            $mapping['subject_columns'] ?? [],
            $subjectMaxMarksByColumn,
            $defaultMaxMarks,
            $subjectLabels,
        );

        foreach ($subjectPracticalMeta as $base => $meta) {
            $subjectMaxMarks[$base] = (float) (($meta['theory_max_marks'] ?? 0) + ($meta['practical_max_marks'] ?? 0));
        }

        $subjects = array_values(array_unique($baseSubjects));
        $seenRolls = [];
        $previewRows = [];
        $batchCounts = [];
        $readyCount = 0;
        $errorCount = 0;

        foreach ($rows as $index => $row) {
            $rowNumber = $index + 2;
            $roll = $this->cell($row, $mapping['roll_column'] ?? null);
            $errors = [];

            if ($roll === '') {
                $errors[] = 'Roll number is required.';
            }

            $normalizedRoll = strtoupper(trim($roll));

            if ($normalizedRoll !== '' && isset($seenRolls[$normalizedRoll])) {
                $errors[] = "Duplicate roll number in file (also on row {$seenRolls[$normalizedRoll]}).";
            } elseif ($normalizedRoll !== '') {
                $seenRolls[$normalizedRoll] = $rowNumber;
            }

            $enrollment = null;
            $batchStudent = null;

            if ($errors === [] && $normalizedRoll !== '') {
                $enrollment = $this->findEnrollmentByRoll($normalizedRoll, $academicSessionId);

                if (! $enrollment) {
                    $errors[] = 'No active enrollment found for this roll number.';
                } else {
                    $batchStudent = BatchStudent::query()
                        ->where('student_id', $enrollment->student_id)
                        ->where('is_active', true)
                        ->when($batchId !== null, fn ($q) => $q->where('batch_id', $batchId))
                        ->when(
                            $academicSessionId !== null,
                            fn ($q) => $q->whereHas('batch', fn ($b) => $b->where('academic_session_id', $academicSessionId)),
                        )
                        ->with('batch')
                        ->first();

                    if (! $batchStudent) {
                        $errors[] = 'Student is not assigned to an active batch.';
                    } elseif ($batchId !== null && (int) $batchStudent->batch_id !== $batchId) {
                        $errors[] = 'Student belongs to a different batch than the filter you selected.';
                    }
                }
            }

            $subjectMarks = [];
            $subjectParts = [];
            $subjectErrors = [];

            foreach ($mapping['subject_columns'] ?? [] as $columnIndex) {
                $colInfo = $columnParts[$columnIndex] ?? ['subject' => ($subjectLabels[$columnIndex] ?? 'Subject'), 'part' => null];
                $subject = $colInfo['subject'];
                $part = $colInfo['part'];
                $colLabel = $subjectLabels[$columnIndex] ?? 'Subject';
                $rawColMax = $subjectMaxMarksByColumn[$columnIndex] ?? $subjectMaxMarksByColumn[(string) $columnIndex] ?? null;
                $maxMarks = ($rawColMax !== null && $rawColMax !== '')
                    ? (float) $rawColMax
                    : ($subjectMaxMarks[$colLabel] ?? $subjectMaxMarks[$subject] ?? $defaultMaxMarks);
                $rawMark = $this->cell($row, $columnIndex);

                if ($rawMark === '') {
                    continue;
                }

                if (! is_numeric($rawMark)) {
                    $subjectErrors[] = "{$colLabel}: mark must be numeric.";

                    continue;
                }

                $mark = (float) $rawMark;
                $rangeError = StudentExamMarksMatrix::obtainedRangeError($mark, $maxMarks);

                if ($rangeError !== null) {
                    $subjectErrors[] = "{$colLabel}: mark {$rangeError}";

                    continue;
                }

                if ($part === 'theory' || $part === 'practical') {
                    $subjectParts[$subject] ??= ['theory_marks' => null, 'practical_marks' => null];
                    $subjectParts[$subject][$part === 'theory' ? 'theory_marks' : 'practical_marks'] = $mark;
                    $subjectMarks[$subject] = (float) (($subjectParts[$subject]['theory_marks'] ?? 0) + ($subjectParts[$subject]['practical_marks'] ?? 0));
                    $subjectParts[$subject]['marks_obtained'] = $subjectMarks[$subject];
                } else {
                    $subjectMarks[$subject] = $mark;
                }
            }

            if ($subjectMarks === [] && $errors === []) {
                $errors[] = 'No subject marks found on this row.';
            }

            $errors = array_merge($errors, $subjectErrors);
            $status = $errors === [] ? 'ready' : 'error';

            if ($status === 'ready') {
                $readyCount++;
                $batchKey = (int) $batchStudent->batch_id;
                $batchCounts[$batchKey] = ($batchCounts[$batchKey] ?? 0) + 1;
            } else {
                $errorCount++;
            }

            $previewRows[] = [
                'row_number' => $rowNumber,
                'roll_number' => $normalizedRoll,
                'student_id' => $enrollment?->student_id,
                'student_name' => $enrollment?->student?->name,
                'batch_id' => $batchStudent?->batch_id,
                'batch_name' => $batchStudent?->batch?->name,
                'subject_marks' => $subjectMarks,
                'subject_parts' => $subjectParts,
                'status' => $status,
                'errors' => $errors,
            ];
        }

        $batches = collect($batchCounts)
            ->map(function (int $count, int $id): array {
                $batch = \App\Models\Batch::query()->find($id);

                return [
                    'id' => $id,
                    'name' => $batch?->name ?? 'Batch #'.$id,
                    'count' => $count,
                ];
            })
            ->values()
            ->all();

        return [
            'rows' => $previewRows,
            'subjects' => $subjects,
            'subject_max_marks' => $subjectMaxMarks,
            'subject_practical_meta' => $subjectPracticalMeta,
            'batches' => $batches,
            'ready_count' => $readyCount,
            'error_count' => $errorCount,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $previewRows
     * @return array{
     *     test_key: string,
     *     sessions_created: int,
     *     sessions_updated: int,
     *     marks_saved: int,
     *     students: int,
     *     batches: int,
     *     errors: list<array{row: int, message: string}>
     * }
     */
    public function import(
        User $staff,
        ActivityType $activityType,
        string $testName,
        string $sessionDate,
        float $defaultMaxMarks,
        array $previewRows,
        array $subjectMaxMarks = [],
        ?string $existingTestKey = null,
        array $subjectPracticalMeta = [],
    ): array {
        if (! $activityType->supportsScoring()) {
            throw new \InvalidArgumentException('Selected activity type does not support marks.');
        }

        $reuseExistingKey = filled($existingTestKey);
        $fallbackTestKey = $reuseExistingKey
            ? trim((string) $existingTestKey)
            : $this->buildTestKey($testName, $sessionDate);

        if ($reuseExistingKey) {
            PublishedResultsGate::assertMarksEditableForGroupKey($fallbackTestKey);
        }

        $readyRows = collect($previewRows)->where('status', 'ready')->values();

        /** @var array<int, array<string, array<int, float>>> $batchSubjectScores batch => subject => student => mark */
        $batchSubjectScores = [];

        foreach ($readyRows as $row) {
            $batchId = (int) $row['batch_id'];
            $studentId = (int) $row['student_id'];
            $partsMap = is_array($row['subject_parts'] ?? null) ? $row['subject_parts'] : [];

            foreach ($row['subject_marks'] as $subject => $mark) {
                $batchSubjectScores[$batchId][$subject][$studentId] = isset($partsMap[$subject])
                    ? $partsMap[$subject]
                    : (float) $mark;
            }
        }

        $sessionsCreated = 0;
        $sessionsUpdated = 0;
        $marksSaved = 0;
        $errors = [];
        $firstTestKey = null;

        foreach ($batchSubjectScores as $batchId => $subjects) {
            $testKey = $reuseExistingKey
                ? $fallbackTestKey
                : $this->buildTestKey($testName, $sessionDate, (int) $batchId);

            if (! $reuseExistingKey) {
                PublishedResultsGate::assertMarksEditableForGroupKey($testKey);
            }

            $firstTestKey ??= $testKey;

            foreach ($subjects as $subject => $studentScores) {
                try {
                    [$session, $created] = $this->findOrCreateSession(
                        $activityType,
                        $batchId,
                        $testName,
                        $sessionDate,
                        $testKey,
                        $subject,
                        (float) ($subjectMaxMarks[$subject] ?? $defaultMaxMarks),
                        $staff,
                        $reuseExistingKey,
                        $subjectPracticalMeta[$subject] ?? [],
                    );

                    if ($created) {
                        $sessionsCreated++;
                    } else {
                        $sessionsUpdated++;
                    }

                    $marksSaved += $this->attendance->importStudentScores($session, $studentScores, $staff);
                } catch (\Throwable $exception) {
                    $errors[] = [
                        'row' => 0,
                        'message' => "{$subject} ({$sessionDate}): ".$exception->getMessage(),
                    ];
                }
            }
        }

        $reportedKey = $firstTestKey ?? $fallbackTestKey;

        if ($marksSaved > 0) {
            $this->audit->log(
                'activity_marks_imported',
                null,
                null,
                [
                    'test_key' => $reportedKey,
                    'test_name' => $testName,
                    'session_date' => $sessionDate,
                    'marks_saved' => $marksSaved,
                    'sessions_created' => $sessionsCreated,
                    'sessions_updated' => $sessionsUpdated,
                ],
                user: $staff,
            );
        }

        return [
            'test_key' => $reportedKey,
            'test_name' => $testName,
            'session_date' => $sessionDate,
            'sessions_created' => $sessionsCreated,
            'sessions_updated' => $sessionsUpdated,
            'marks_saved' => $marksSaved,
            'students' => $readyRows->pluck('student_id')->unique()->count(),
            'batches' => count($batchSubjectScores),
            'errors' => $errors,
        ];
    }

    /**
     * @param  list<int>  $subjectColumnIndexes
     * @param  array<int|string, string>  $subjectLabelsByColumn
     * @return array<int, string>
     */
    protected function subjectLabels(array $headers, array $subjectColumnIndexes, array $subjectLabelsByColumn = []): array
    {
        $labels = [];

        foreach ($subjectColumnIndexes as $index) {
            $override = trim((string) ($subjectLabelsByColumn[$index] ?? $subjectLabelsByColumn[(string) $index] ?? ''));
            $labels[$index] = $override !== ''
                ? ExamSubjectCatalog::canonicalDisplayName($override)
                : ExamSubjectCatalog::resolveLabel($headers[$index] ?? null);
        }

        return $labels;
    }

    /**
     * @param  list<int>  $subjectColumnIndexes
     * @param  array<int, float|int|string>  $subjectMaxMarksByColumn
     * @param  array<int, string>  $subjectLabels
     * @return array<string, float>
     */
    protected function resolvedSubjectMaxMarks(
        array $headers,
        array $subjectColumnIndexes,
        array $subjectMaxMarksByColumn,
        float $defaultMaxMarks,
        array $subjectLabels = [],
    ): array {
        $resolved = [];

        foreach ($subjectColumnIndexes as $columnIndex) {
            $label = $subjectLabels[$columnIndex] ?? ExamSubjectCatalog::resolveLabel($headers[$columnIndex] ?? null);
            $rawMax = $subjectMaxMarksByColumn[$columnIndex]
                ?? $subjectMaxMarksByColumn[(string) $columnIndex]
                ?? null;
            $resolved[$label] = $rawMax !== null && $rawMax !== ''
                ? (float) $rawMax
                : $defaultMaxMarks;
        }

        return $resolved;
    }

    /**
     * @param  list<string|null>  $row
     */
    protected function cell(array $row, ?int $index): string
    {
        if ($index === null) {
            return '';
        }

        return trim((string) ($row[$index] ?? ''));
    }

    protected function findEnrollmentByRoll(string $normalizedRoll, ?int $academicSessionId = null): ?Enrollment
    {
        return Enrollment::query()
            ->where('is_active', true)
            ->whereRaw('UPPER(TRIM(enrollment_number)) = ?', [$normalizedRoll])
            ->when(
                $academicSessionId,
                fn ($query) => $query->where('academic_session_id', $academicSessionId),
            )
            ->with('student')
            ->first();
    }

    /**
     * @return array{0: ActivitySession, 1: bool} session and whether it was created
     */
    protected function findOrCreateSession(
        ActivityType $activityType,
        int $batchId,
        string $testName,
        string $sessionDate,
        string $testKey,
        string $subject,
        float $defaultMaxMarks,
        User $staff,
        bool $matchByTestKeyOnly = false,
        array $practicalMeta = [],
    ): array {
        $canonicalSubject = ExamSubjectCatalog::canonicalDisplayName($subject);
        $existing = $this->findExistingSession(
            $activityType,
            $batchId,
            $sessionDate,
            $testKey,
            $canonicalSubject,
            $matchByTestKeyOnly,
        );

        $extraMeta = ! empty($practicalMeta['has_practical']) ? [
            'has_practical' => true,
            'theory_max_marks' => $practicalMeta['theory_max_marks'] ?? null,
            'practical_max_marks' => $practicalMeta['practical_max_marks'] ?? null,
        ] : [];

        if ($existing) {
            $metadata = is_array($existing->metadata) ? $existing->metadata : [];
            $metadata['test_name'] = $testName;
            $metadata['subject'] = $canonicalSubject;
            $metadata['max_marks'] = $defaultMaxMarks;
            foreach ($extraMeta as $k => $v) {
                $metadata[$k] = $v;
            }
            $existing->metadata = $metadata;
            $existing->title = "{$testName} — {$canonicalSubject}";
            $existing->save();

            return [$existing, false];
        }

        $session = ActivitySession::query()->create([
            'activity_type_id' => $activityType->id,
            'title' => "{$testName} — {$canonicalSubject}",
            'session_date' => $sessionDate,
            'batch_id' => $batchId,
            'metadata' => array_merge([
                'test_key' => $testKey,
                'test_name' => $testName,
                'subject' => $canonicalSubject,
                'max_marks' => $defaultMaxMarks,
            ], $extraMeta),
            'created_by_user_id' => $staff->id,
        ]);

        return [$session, true];
    }

    protected function findExistingSession(
        ActivityType $activityType,
        int $batchId,
        string $sessionDate,
        string $testKey,
        string $subject,
        bool $matchByTestKeyOnly = false,
    ): ?ActivitySession {
        $names = ExamSubjectCatalog::matchingStoredNames($subject);

        $query = ActivitySession::query()
            ->where('activity_type_id', $activityType->id)
            ->where('batch_id', $batchId)
            ->where('metadata->test_key', $testKey)
            ->where(function ($query) use ($names): void {
                foreach ($names as $index => $name) {
                    if ($index === 0) {
                        $query->where('metadata->subject', $name);

                        continue;
                    }

                    $query->orWhere('metadata->subject', $name);
                }
            });

        if (! $matchByTestKeyOnly) {
            $query->whereDate('session_date', $sessionDate);
        }

        return $query->first();
    }
}
