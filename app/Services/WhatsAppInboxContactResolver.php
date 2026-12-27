<?php

namespace App\Services;

use App\Enums\StudentStatus;
use App\Enums\WhatsAppContactKind;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\User;
use App\Support\WhatsAppInboxContact;
use Illuminate\Support\Collection;

class WhatsAppInboxContactResolver
{
    public function __construct(
        protected StudentWhatsAppThreadService $thread,
    ) {}

    public function resolve(string $phone): WhatsAppInboxContact
    {
        $normalized = $this->thread->normalizePhoneForStorage($phone);

        if ($normalized === '') {
            return WhatsAppInboxContact::unknown();
        }

        return $this->resolveMany([$normalized])->get($normalized) ?? WhatsAppInboxContact::unknown();
    }

    /**
     * @param  list<string>  $phones
     * @return Collection<string, WhatsAppInboxContact> keyed by normalized 91… phone
     */
    public function resolveMany(array $phones): Collection
    {
        $normalizedPhones = collect($phones)
            ->map(fn (string $phone): string => $this->thread->normalizePhoneForStorage($phone))
            ->filter()
            ->unique()
            ->values();

        if ($normalizedPhones->isEmpty()) {
            return collect();
        }

        $tenDigits = $normalizedPhones
            ->map(fn (string $phone): string => $this->tenDigit($phone))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $studentsByTen = $this->studentsByTenDigit($tenDigits);
        $staffByTen = $this->staffByTenDigit($tenDigits);

        return $normalizedPhones->mapWithKeys(function (string $phone) use ($studentsByTen, $staffByTen): array {
            $ten = $this->tenDigit($phone);
            $students = $ten !== '' ? ($studentsByTen[$ten] ?? []) : [];
            $staff = $ten !== '' ? ($staffByTen[$ten] ?? null) : null;

            return [$phone => $this->buildContact($students, $staff)];
        });
    }

    /**
     * @param  list<Student>  $students
     */
    protected function buildContact(array $students, ?User $staff): WhatsAppInboxContact
    {
        $student = $this->preferredStudent($students);

        if ($student === null && $staff === null) {
            return WhatsAppInboxContact::unknown();
        }

        $tags = [];
        $kind = WhatsAppContactKind::Unknown;
        $displayName = 'Unknown contact';

        if ($staff !== null) {
            $tags[] = WhatsAppContactKind::Staff;
            $kind = WhatsAppContactKind::Staff;
            $displayName = (string) $staff->name;
        }

        if ($student !== null) {
            $studentKind = $this->studentKind($student);
            $tags[] = $studentKind;
            // Prefer student/lead as the primary CRM contact for WhatsApp parent chats.
            $kind = $studentKind;
            $familyLabel = $this->familyLabel($students);
            $displayName = $familyLabel !== '' ? $familyLabel : (string) $student->name;
        }

        return new WhatsAppInboxContact(
            displayName: $displayName !== '' ? $displayName : 'Unknown contact',
            kind: $kind,
            tags: $tags,
            student: $student,
            staff: $staff,
            students: $students,
        );
    }

    /**
     * @param  list<Student>  $students
     */
    protected function preferredStudent(array $students): ?Student
    {
        if ($students === []) {
            return null;
        }

        usort($students, function (Student $left, Student $right): int {
            return [$this->studentRank($left), mb_strtolower($left->name), $left->id]
                <=> [$this->studentRank($right), mb_strtolower($right->name), $right->id];
        });

        return $students[0];
    }

    /**
     * @param  list<Student>  $students
     */
    protected function familyLabel(array $students): string
    {
        $names = [];

        foreach ($students as $student) {
            $name = trim((string) $student->name);

            if ($name !== '' && ! in_array($name, $names, true)) {
                $names[] = $name;
            }
        }

        if (count($names) <= 1) {
            return $names[0] ?? '';
        }

        if (count($names) === 2) {
            return $names[0].' & '.$names[1];
        }

        return $names[0].' & '.(count($names) - 1).' more';
    }

    protected function studentRank(Student $student): int
    {
        $status = $student->status instanceof StudentStatus
            ? $student->status
            : StudentStatus::tryFrom((string) $student->status);

        return match ($status) {
            StudentStatus::Enrolled, StudentStatus::Completed => 0,
            default => 1,
        };
    }

    protected function studentKind(Student $student): WhatsAppContactKind
    {
        $status = $student->status instanceof StudentStatus
            ? $student->status
            : StudentStatus::tryFrom((string) $student->status);

        return $status === StudentStatus::Enquiry
            ? WhatsAppContactKind::Lead
            : WhatsAppContactKind::Student;
    }

    /**
     * @param  list<string>  $tenDigits
     * @return array<string, list<Student>>
     */
    protected function studentsByTenDigit(array $tenDigits): array
    {
        if ($tenDigits === []) {
            return [];
        }

        $wanted = array_fill_keys($tenDigits, true);
        $map = [];

        foreach (array_chunk(array_keys($wanted), 50) as $chunk) {
            Student::query()
                ->where(function ($query) use ($chunk): void {
                    $this->applyTenDigitSqlFilter($query, ['mobile', 'alternate_mobile'], $chunk);
                })
                ->orderBy('name')
                ->get(['id', 'name', 'mobile', 'alternate_mobile', 'status'])
                ->each(function (Student $student) use (&$map, $wanted): void {
                    foreach ([$student->mobile, $student->alternate_mobile] as $value) {
                        $ten = $this->tenDigit((string) $value);

                        if ($ten === '' || ! isset($wanted[$ten]) || isset($map[$ten][$student->id])) {
                            continue;
                        }

                        $map[$ten][$student->id] = $student;
                    }
                });
        }

        return array_map(
            fn (array $students): array => array_values($students),
            $map,
        );
    }

    /**
     * Match users.mobile and staff_profiles.mobile (both stored as 10-digit usually).
     *
     * @param  list<string>  $tenDigits
     * @return array<string, User>
     */
    protected function staffByTenDigit(array $tenDigits): array
    {
        if ($tenDigits === []) {
            return [];
        }

        $wanted = array_fill_keys($tenDigits, true);
        $map = [];

        foreach (array_chunk(array_keys($wanted), 50) as $chunk) {
            User::query()
                ->where('is_active', true)
                ->whereNotNull('mobile')
                ->where('mobile', '!=', '')
                ->where(function ($query) use ($chunk): void {
                    $this->applyTenDigitSqlFilter($query, ['mobile'], $chunk);
                })
                ->orderByDesc('id')
                ->get(['id', 'name', 'mobile'])
                ->each(function (User $user) use (&$map, $wanted): void {
                    $ten = $this->tenDigit((string) $user->mobile);

                    if ($ten === '' || ! isset($wanted[$ten]) || isset($map[$ten])) {
                        return;
                    }

                    $map[$ten] = $user;
                });

            StaffProfile::query()
                ->with(['user:id,name,mobile,is_active'])
                ->whereNotNull('mobile')
                ->where('mobile', '!=', '')
                ->where(function ($query) use ($chunk): void {
                    $this->applyTenDigitSqlFilter($query, ['mobile'], $chunk);
                })
                ->orderByDesc('id')
                ->get()
                ->each(function (StaffProfile $profile) use (&$map, $wanted): void {
                    $user = $profile->user;

                    if (! $user || ! $user->is_active) {
                        return;
                    }

                    $ten = $this->tenDigit((string) $profile->mobile);

                    if ($ten === '' || ! isset($wanted[$ten]) || isset($map[$ten])) {
                        return;
                    }

                    $map[$ten] = $user;
                });
        }

        return $map;
    }

    /**
     * Pre-filter rows in SQL by trailing 10-digit suffix (or last-4 digit fallback for formatted numbers)
     * so large tables never hydrate unrelated rows into memory.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<\Illuminate\Database\Eloquent\Model>  $query
     * @param  list<string>  $columns
     * @param  list<string>  $tenDigits
     */
    protected function applyTenDigitSqlFilter($query, array $columns, array $tenDigits): void
    {
        foreach ($columns as $column) {
            foreach ($tenDigits as $ten) {
                $suffix = strlen($ten) >= 4 ? substr($ten, -4) : $ten;
                $query->orWhere($column, 'like', '%'.$suffix);
            }
        }
    }

    protected function tenDigit(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            return substr($digits, 2);
        }

        if (strlen($digits) === 10) {
            return $digits;
        }

        return '';
    }
}
