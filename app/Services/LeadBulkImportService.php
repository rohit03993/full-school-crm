<?php

namespace App\Services;

use App\Enums\Gender;
use App\Enums\NumberSequenceType;
use App\Enums\LeadSource;
use App\Enums\LeadTagKind;
use App\Enums\StudentStatus;
use App\Enums\VisitStatus;
use Carbon\Carbon;
use App\Models\Enquiry;
use App\Models\LeadImport;
use App\Models\LeadTag;
use App\Models\Student;
use App\Models\User;
use App\Models\Visit;
use App\Support\IndianMobileNumber;
use App\Support\LeadBulkImportFields;
use App\Support\LeadClassName;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class LeadBulkImportService
{
    public const MAX_ROWS = 50000;

    public const CHUNK_SIZE = 400;

    public function __construct(
        protected EnquiryService $enquiries,
        protected StudentMobileService $mobiles,
        protected NumberGeneratorService $numbers,
    ) {}

    /**
     * @param  list<array<string, mixed>>  $mappedRows
     */
    public function begin(User $staff, string $filename, array $mappedRows, ?string $sourceName = null): LeadImport
    {
        $cleanSource = trim((string) $sourceName);

        if ($cleanSource === '') {
            $cleanSource = pathinfo($filename, PATHINFO_FILENAME);
            $cleanSource = trim($cleanSource) !== '' ? trim($cleanSource) : 'School list';
        }

        $import = LeadImport::query()->create([
            'user_id' => $staff->id,
            'original_filename' => $filename,
            'source_name' => mb_substr($cleanSource, 0, 120),
            'status' => 'processing',
            'total_rows' => count($mappedRows),
            'school_counts' => [],
            'class_counts' => [],
            'skipped_samples' => [],
        ]);

        $path = 'lead-bulk-imports/'.$import->id.'.jsonl';
        $lines = [];

        foreach ($mappedRows as $index => $row) {
            $lines[] = json_encode([
                'row' => $index + 2,
                'data' => $row,
            ], JSON_UNESCAPED_UNICODE);
        }

        Storage::disk('local')->put($path, implode("\n", $lines));

        $import->update(['rows_path' => $path]);

        return $import->fresh();
    }

    /**
     * @return array{done: bool, processed: int}
     */
    public function processNextChunk(LeadImport $import, User $staff): array
    {
        if ($import->status === 'completed' || $import->processed_rows >= $import->total_rows) {
            $this->finish($import);

            return ['done' => true, 'processed' => 0];
        }

        $slice = $this->readSlice($import);

        if ($slice['rows'] === []) {
            $this->finish($import);

            return ['done' => true, 'processed' => 0];
        }

        $numbers = $this->numbers->allocate(NumberSequenceType::Enquiry, count($slice['rows']));

        $schoolCounts = $import->school_counts ?? [];
        $classCounts = $import->class_counts ?? [];
        $samples = $import->skipped_samples ?? [];
        $created = 0;
        $existing = 0;
        $enrolled = 0;
        $invalid = 0;

        foreach ($slice['rows'] as $index => $item) {
            $result = $this->importOne($staff, $item['data'], $numbers[$index] ?? null, $import->id, $import->source_name);

            if ($result['status'] === 'created') {
                $created++;
                $school = $result['school'];
                $className = $result['class'];

                if ($school !== null) {
                    $schoolCounts[$school] = ($schoolCounts[$school] ?? 0) + 1;
                }

                if ($className !== null) {
                    $classCounts[$className] = ($classCounts[$className] ?? 0) + 1;
                }
            } elseif ($result['status'] === 'existing') {
                $existing++;
                $samples = $this->rememberSample($samples, $item, $result, 'duplicate', 100);
            } elseif ($result['status'] === 'enrolled') {
                $enrolled++;
                $samples = $this->rememberSample($samples, $item, $result, 'duplicate', 100);
            } else {
                $invalid++;
                $samples = $this->rememberSample($samples, $item, $result, 'invalid', 40);
            }
        }

        $processed = $import->processed_rows + count($slice['rows']);

        $import->update([
            'processed_rows' => $processed,
            'rows_byte_offset' => $slice['byte_offset'],
            'created_count' => $import->created_count + $created,
            'skipped_existing_lead' => $import->skipped_existing_lead + $existing,
            'skipped_enrolled' => $import->skipped_enrolled + $enrolled,
            'skipped_invalid' => $import->skipped_invalid + $invalid,
            'school_counts' => $schoolCounts,
            'class_counts' => $classCounts,
            'skipped_samples' => $samples,
        ]);

        if ($processed >= $import->total_rows) {
            $this->finish($import->fresh());
        }

        \App\Support\CrmCacheInvalidator::afterEnquiryChange();

        return [
            'done' => $processed >= $import->total_rows,
            'processed' => count($slice['rows']),
        ];
    }

    /**
     * @param  list<list<string|null>>  $rows
     * @param  array<int, string>  $mapping
     * @param  list<string|null>  $headers
     * @return list<array<string, mixed>>
     */
    public function mapRows(array $rows, array $mapping, array $headers = []): array
    {
        $mapped = [];

        foreach ($rows as $row) {
            $data = [
                LeadBulkImportFields::NAME => null,
                LeadBulkImportFields::FATHER_NAME => null,
                LeadBulkImportFields::MOBILE => null,
                LeadBulkImportFields::ALTERNATE_MOBILE => null,
                LeadBulkImportFields::SCHOOL => null,
                LeadBulkImportFields::CLASS_NAME => null,
                LeadBulkImportFields::ADDRESS => null,
                LeadBulkImportFields::CITY => null,
                LeadBulkImportFields::STATE => null,
                LeadBulkImportFields::PINCODE => null,
                LeadBulkImportFields::EMAIL => null,
                LeadBulkImportFields::GENDER => null,
                LeadBulkImportFields::DATE_OF_BIRTH => null,
                LeadBulkImportFields::EXTRA => [],
            ];

            foreach ($mapping as $index => $field) {
                if ($field === LeadBulkImportFields::SKIP) {
                    continue;
                }

                $value = $row[$index] ?? null;
                $text = filled($value) ? trim((string) $value) : null;

                if ($field === LeadBulkImportFields::EXTRA) {
                    if ($text !== null) {
                        $label = trim((string) ($headers[$index] ?? ''));
                        $data[LeadBulkImportFields::EXTRA][] = [
                            'label' => $label !== '' ? $label : 'Column '.($index + 1),
                            'value' => $text,
                        ];
                    }

                    continue;
                }

                if (! array_key_exists($field, $data) || $field === LeadBulkImportFields::EXTRA) {
                    continue;
                }

                $data[$field] = $text;
            }

            $mapped[] = $data;
        }

        return $mapped;
    }

    public function assignLabels(Enquiry $enquiry, string $schoolRaw, string $classRaw): void
    {
        $schoolDisplay = $this->schoolDisplay($schoolRaw);
        $classDisplay = $this->classDisplay($classRaw);

        $enquiry->update([
            'lead_school_tag_id' => $schoolDisplay !== ''
                ? $this->tag(LeadTagKind::School, $schoolDisplay)->id
                : null,
            'lead_class_tag_id' => $classDisplay !== ''
                ? $this->tag(LeadTagKind::ClassName, $classDisplay)->id
                : null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{status: string, reason: string|null, name: string|null, school: string|null, class: string|null}
     */
    protected function importOne(User $staff, array $data, ?string $enquiryNumber = null, ?int $leadImportId = null, ?string $excelSourceName = null): array
    {
        $name = trim((string) ($data[LeadBulkImportFields::NAME] ?? ''));
        $schoolRaw = trim((string) ($data[LeadBulkImportFields::SCHOOL] ?? ''));
        $blank = [
            'status' => 'invalid',
            'reason' => null,
            'name' => $name !== '' ? $name : null,
            'school' => null,
            'class' => null,
        ];

        if ($name === '') {
            return [...$blank, 'reason' => 'Student name is empty'];
        }

        $mobile = IndianMobileNumber::normalizeFromSpreadsheet($data[LeadBulkImportFields::MOBILE] ?? null);

        if ($mobile === null) {
            $rawMobile = trim((string) ($data[LeadBulkImportFields::MOBILE] ?? ''));
            $reason = $rawMobile === ''
                ? 'Mobile is empty'
                : (IndianMobileNumber::isLossyScientificNotation($rawMobile)
                    ? 'Mobile lost digits in Excel. Format that column as Text and upload the Excel file again.'
                    : 'Mobile is not a valid 10-digit number');

            return [...$blank, 'reason' => $reason];
        }

        $alternateRaw = $data[LeadBulkImportFields::ALTERNATE_MOBILE] ?? null;
        $alternate = null;

        if (filled($alternateRaw)) {
            $alternate = IndianMobileNumber::normalizeFromSpreadsheet($alternateRaw);

            if ($alternate === null) {
                return [...$blank, 'reason' => 'Second mobile is not a valid 10-digit number'];
            }

            if ($alternate === $mobile) {
                $alternate = null;
            }
        }

        $father = trim((string) ($data[LeadBulkImportFields::FATHER_NAME] ?? ''));
        $father = $father !== '' ? $father : null;
        $profile = $this->profileFromRow($data);

        $holder = $this->studentWithNumber($mobile);
        $duplicateNumber = $mobile;

        if (! $holder instanceof Student && $alternate !== null) {
            $holder = $this->studentWithNumber($alternate);
            $duplicateNumber = $alternate;
        }

        if ($holder instanceof Student && ($this->mobileBelongsToProtectedStudent($mobile) || ($alternate !== null && $this->mobileBelongsToProtectedStudent($alternate)))) {
            return [
                'status' => 'enrolled',
                'reason' => 'Duplicate number. This mobile already belongs to a student',
                'name' => $name,
                'mobile' => $duplicateNumber,
                'school' => null,
                'class' => null,
            ];
        }

        if ($holder instanceof Student && $holder->enquiries()->exists()) {
            $inThisFile = $leadImportId !== null
                && $holder->enquiries()->where('lead_import_id', $leadImportId)->exists();

            return [
                'status' => 'existing',
                'reason' => $inThisFile
                    ? 'Duplicate number in this file'
                    : 'Duplicate number. This mobile is already a lead',
                'name' => $name,
                'mobile' => $duplicateNumber,
                'school' => null,
                'class' => null,
            ];
        }

        $same = $holder instanceof Student
            ? $holder
            : $this->mobiles->findSamePerson($mobile, $name, $father);

        $school = $schoolRaw !== ''
            ? $this->tag(LeadTagKind::School, $this->schoolDisplay($schoolRaw))
            : null;
        $classDisplay = $this->classDisplay((string) ($data[LeadBulkImportFields::CLASS_NAME] ?? ''));
        $classTag = $classDisplay !== '' ? $this->tag(LeadTagKind::ClassName, $classDisplay) : null;

        $summary = 'School list import.';

        if ($school !== null) {
            $summary .= ' School: '.$school->name.'.';
        }

        if ($classTag !== null) {
            $summary .= ' Class: '.$classTag->name.'.';
        }

        $extraNote = $this->extraNote($profile['extra']);

        if ($extraNote !== '') {
            $summary .= ' Extra: '.$extraNote;
        }

        $payload = [
            'name' => $name,
            'father_name' => $father,
            'mobile' => $mobile,
            'alternate_mobile' => $alternate,
            'address' => $profile['address'],
            'city' => $profile['city'],
            'state' => $profile['state'],
            'pincode' => $profile['pincode'],
            'email' => $profile['email'],
            'gender' => $profile['gender'],
            'date_of_birth' => $profile['date_of_birth'],
            'discussion_summary' => $summary,
            'remarks' => Visit::SCHOOL_LIST_IMPORT_REMARKS,
            'visit_status' => VisitStatus::NotCalled->value,
            'enquiry_number' => $enquiryNumber,
        ];

        try {
            if ($same instanceof Student) {
                $enquiry = $this->enquiries->createForExistingStudent($same, $payload, $staff, LeadSource::SchoolList, true);
            } else {
                $enquiry = $this->enquiries->create($payload, $staff, LeadSource::SchoolList, true);
            }
        } catch (ValidationException $exception) {
            $reason = collect($exception->errors())->flatten()->first();

            return [...$blank, 'reason' => is_string($reason) ? $reason : 'This row could not be saved'];
        } catch (\Throwable $exception) {
            return [...$blank, 'reason' => 'This row could not be saved'];
        }

        $enquiry->update([
            'lead_school_tag_id' => $school?->id,
            'lead_class_tag_id' => $classTag?->id,
            'lead_import_id' => $leadImportId,
            'excel_source_name' => filled($excelSourceName) ? mb_substr(trim((string) $excelSourceName), 0, 120) : null,
        ]);

        $this->fillEmptyStudentDetails($enquiry->student, $profile);

        return [
            'status' => 'created',
            'reason' => null,
            'name' => $name,
            'mobile' => $mobile,
            'school' => $school?->name,
            'class' => $classTag?->name,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{address: ?string, city: ?string, state: ?string, pincode: ?string, email: ?string, gender: ?string, date_of_birth: ?string, extra: list<array{label: string, value: string}>}
     */
    protected function profileFromRow(array $data): array
    {
        $extra = [];

        foreach ($data[LeadBulkImportFields::EXTRA] ?? [] as $item) {
            if (! is_array($item)) {
                continue;
            }

            $label = trim((string) ($item['label'] ?? ''));
            $value = trim((string) ($item['value'] ?? ''));

            if ($value === '') {
                continue;
            }

            $extra[] = [
                'label' => $label !== '' ? $label : 'Extra',
                'value' => $value,
            ];
        }

        $address = $this->nullableText($data[LeadBulkImportFields::ADDRESS] ?? null);
        $city = $this->nullableText($data[LeadBulkImportFields::CITY] ?? null);
        $state = $this->nullableText($data[LeadBulkImportFields::STATE] ?? null);
        $pincode = $this->nullableText($data[LeadBulkImportFields::PINCODE] ?? null);

        if ($pincode !== null) {
            $pincode = preg_replace('/\s+/', '', $pincode) ?? $pincode;
            $pincode = mb_substr($pincode, 0, 10);
        }

        $emailRaw = $this->nullableText($data[LeadBulkImportFields::EMAIL] ?? null);
        $email = null;

        if ($emailRaw !== null) {
            $emailCandidate = strtolower($emailRaw);

            if (filter_var($emailCandidate, FILTER_VALIDATE_EMAIL)) {
                $email = $emailCandidate;
            } else {
                $extra[] = ['label' => 'Email', 'value' => $emailRaw];
            }
        }

        $genderRaw = $this->nullableText($data[LeadBulkImportFields::GENDER] ?? null);
        $gender = $genderRaw !== null ? $this->parseGender($genderRaw) : null;

        if ($genderRaw !== null && $gender === null) {
            $extra[] = ['label' => 'Gender', 'value' => $genderRaw];
        }

        $dobRaw = $this->nullableText($data[LeadBulkImportFields::DATE_OF_BIRTH] ?? null);
        $dateOfBirth = $dobRaw !== null ? $this->parseOptionalDate($dobRaw) : null;

        if ($dobRaw !== null && $dateOfBirth === null) {
            $extra[] = ['label' => 'Date of birth', 'value' => $dobRaw];
        }

        return [
            'address' => $address,
            'city' => $city,
            'state' => $state,
            'pincode' => $pincode,
            'email' => $email,
            'gender' => $gender,
            'date_of_birth' => $dateOfBirth,
            'extra' => $extra,
        ];
    }

    /**
     * @param  array{address: ?string, city: ?string, state: ?string, pincode: ?string, email: ?string, gender: ?string, date_of_birth: ?string, extra: list<array{label: string, value: string}>}  $profile
     */
    protected function fillEmptyStudentDetails(?Student $student, array $profile): void
    {
        if (! $student instanceof Student) {
            return;
        }

        $updates = [];

        foreach (['address', 'city', 'state', 'pincode', 'email', 'gender', 'date_of_birth'] as $field) {
            $value = $profile[$field] ?? null;

            if (filled($value) && blank($student->{$field})) {
                $updates[$field] = $value;
            }
        }

        if ($updates !== []) {
            $student->update($updates);
        }
    }

    /**
     * @param  list<array{label: string, value: string}>  $extra
     */
    protected function extraNote(array $extra): string
    {
        $parts = [];

        foreach ($extra as $item) {
            $parts[] = $item['label'].': '.$item['value'];
        }

        return implode('. ', $parts);
    }

    protected function nullableText(mixed $value): ?string
    {
        $text = trim((string) $value);

        return $text !== '' ? $text : null;
    }

    protected function parseGender(string $value): ?string
    {
        $normalized = strtolower(trim($value));

        $gender = match ($normalized) {
            'm', 'male', 'boy' => Gender::Male,
            'f', 'female', 'girl' => Gender::Female,
            'other', 'o' => Gender::Other,
            default => Gender::tryFrom($normalized),
        };

        return $gender?->value;
    }

    protected function parseOptionalDate(mixed $value): ?string
    {
        if (blank($value)) {
            return null;
        }

        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        if (is_numeric($value)) {
            $serial = (float) $value;

            if ($serial >= 1 && $serial <= 60000) {
                try {
                    return Carbon::createFromTimestampUTC((int) (($serial - 25569) * 86400))->toDateString();
                } catch (\Throwable) {
                }
            }
        }

        try {
            return Carbon::parse($value)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    protected function studentWithNumber(string $mobile): ?Student
    {
        return Student::query()
            ->where(function ($query) use ($mobile): void {
                $query->where('mobile', $mobile)
                    ->orWhere('alternate_mobile', $mobile);
            })
            ->first();
    }

    /**
     * @param  list<array<string, mixed>>  $samples
     * @param  array{row: int, data: array<string, string|null>}  $item
     * @param  array{status: string, reason: string|null, name: string|null, mobile?: string|null}  $result
     * @return list<array<string, mixed>>
     */
    protected function rememberSample(array $samples, array $item, array $result, string $kind, int $limit): array
    {
        $shown = 0;

        foreach ($samples as $sample) {
            if (($sample['kind'] ?? 'invalid') === $kind) {
                $shown++;
            }
        }

        if ($shown >= $limit) {
            return $samples;
        }

        $samples[] = [
            'kind' => $kind,
            'row' => $item['row'],
            'reason' => $result['reason'],
            'name' => $result['name'],
            'mobile' => $result['mobile'] ?? null,
        ];

        return $samples;
    }

    protected function mobileBelongsToProtectedStudent(string $mobile): bool
    {
        return Student::query()
            ->where(function ($query) use ($mobile): void {
                $query->where('mobile', $mobile)
                    ->orWhere('alternate_mobile', $mobile);
            })
            ->where(function ($query): void {
                $query->whereIn('status', [
                    StudentStatus::Enrolled->value,
                    StudentStatus::Completed->value,
                    StudentStatus::Dropped->value,
                    StudentStatus::Approved->value,
                    StudentStatus::AdmissionSubmitted->value,
                    StudentStatus::VerificationPending->value,
                ])->orWhereHas('activeEnrollment');
            })
            ->exists();
    }

    protected function tag(LeadTagKind $kind, string $display): LeadTag
    {
        $key = mb_strtolower($display);

        return LeadTag::query()->firstOrCreate(
            [
                'kind' => $kind->value,
                'name_key' => $key,
            ],
            [
                'name' => $display,
            ],
        );
    }

    public function schoolDisplay(string $raw): string
    {
        $value = preg_replace('/\s+/u', ' ', trim($raw)) ?? '';

        return trim($value);
    }

    public function classDisplay(string $raw): string
    {
        return LeadClassName::normalize($raw);
    }

    protected function finish(LeadImport $import): void
    {
        if ($import->rows_path) {
            Storage::disk('local')->delete($import->rows_path);
        }

        $import->update([
            'status' => 'completed',
            'rows_path' => null,
            'processed_rows' => $import->total_rows,
        ]);
    }

    /**
     * @return array{rows: list<array{row: int, data: array<string, string|null>}>, byte_offset: int}
     */
    protected function readSlice(LeadImport $import): array
    {
        $empty = ['rows' => [], 'byte_offset' => (int) $import->rows_byte_offset];

        if (! filled($import->rows_path)) {
            return $empty;
        }

        $absolute = Storage::disk('local')->path($import->rows_path);

        if (! is_readable($absolute)) {
            throw new RuntimeException('The uploaded rows could not be read. Upload the file again.');
        }

        $handle = fopen($absolute, 'rb');

        if ($handle === false) {
            throw new RuntimeException('The uploaded rows could not be read. Upload the file again.');
        }

        $taken = 0;
        $slice = [];

        try {
            if ((int) $import->rows_byte_offset > 0) {
                fseek($handle, (int) $import->rows_byte_offset);
            }

            while ($taken < self::CHUNK_SIZE && ($buffer = fgets($handle)) !== false) {
                if (trim($buffer) === '') {
                    continue;
                }

                $decoded = json_decode($buffer, true);

                if (is_array($decoded) && isset($decoded['data']) && is_array($decoded['data'])) {
                    $slice[] = [
                        'row' => (int) ($decoded['row'] ?? 0),
                        'data' => $decoded['data'],
                    ];
                    $taken++;
                }
            }

            $byteOffset = ftell($handle);
        } finally {
            fclose($handle);
        }

        return [
            'rows' => $slice,
            'byte_offset' => $byteOffset === false ? (int) $import->rows_byte_offset : $byteOffset,
        ];
    }
}
