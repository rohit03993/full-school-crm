<?php

namespace App\Services;

use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class StudentMobileService
{
    public function normalize(?string $mobile, string $field = 'mobile'): ?string
    {
        if (blank($mobile)) {
            return null;
        }

        $normalized = preg_replace('/\D/', '', (string) $mobile);

        if (! preg_match('/^[6-9]\d{9}$/', $normalized)) {
            throw ValidationException::withMessages([
                $field => 'Please enter a valid 10-digit Indian mobile number.',
            ]);
        }

        return $normalized;
    }

    public function validateForUpdate(
        Student $student,
        string $mobile,
        ?string $alternateMobile = null,
        ?User $actor = null,
    ): array {
        $mobile = $this->normalize($mobile, 'mobile') ?? '';
        $alternateMobile = filled($alternateMobile)
            ? $this->normalize($alternateMobile, 'alternate_mobile')
            : null;

        if ($mobile === '') {
            throw ValidationException::withMessages([
                'mobile' => 'Mobile number is required.',
            ]);
        }

        if ($alternateMobile !== null && $alternateMobile === $mobile) {
            throw ValidationException::withMessages([
                'alternate_mobile' => 'Alternate mobile must be different from primary mobile.',
            ]);
        }

        return [
            'mobile' => $mobile,
            'alternate_mobile' => $alternateMobile,
        ];
    }

    /**
     * The same child: this number is already saved, and the name matches.
     * If both records have a father's name and those names differ, it is a different child.
     */
    public function findSamePerson(
        string $mobile,
        string $name,
        ?string $fatherName = null,
        bool $restoreIfTrashed = false,
    ): ?Student {
        $mobile = $this->plainTen($mobile) ?? '';

        if ($mobile === '') {
            return null;
        }

        $match = $this->peopleWithNumber($mobile, onlyTrashed: false)
            ->first(fn (Student $student): bool => $this->isSamePerson($student, $name, $fatherName));

        if ($match !== null || ! $restoreIfTrashed) {
            return $match;
        }

        $trashed = $this->peopleWithNumber($mobile, onlyTrashed: true)
            ->first(fn (Student $student): bool => $this->isSamePerson($student, $name, $fatherName));

        if ($trashed !== null) {
            $trashed->restore();
        }

        return $trashed;
    }

    public function isSamePerson(Student $student, string $name, ?string $fatherName = null): bool
    {
        if (! $this->namesMatch($student->name, $name)) {
            return false;
        }

        $father = $this->compactName((string) $fatherName);
        $existingFather = $this->compactName((string) $student->father_name);

        return $father === '' || $existingFather === '' || $father === $existingFather;
    }

    /**
     * Other children who share this student's mobile or alternate number.
     *
     * @return Collection<int, Student>
     */
    public function siblingsOf(Student $student): Collection
    {
        $numbers = array_values(array_unique(array_filter([
            $this->plainTen($student->mobile),
            $this->plainTen($student->alternate_mobile),
        ])));

        if ($numbers === []) {
            return collect();
        }

        return Student::query()
            ->with('activeEnrollment')
            ->whereKeyNot($student->id)
            ->where(function ($query) use ($numbers): void {
                $query->whereIn('mobile', $numbers)
                    ->orWhereIn('alternate_mobile', $numbers);
            })
            ->orderBy('name')
            ->get()
            ->unique('id')
            ->values();
    }

    /**
     * Students grouped by each requested number (primary or alternate).
     *
     * @param  list<string>  $mobiles
     * @return Collection<string, Collection<int, Student>>
     */
    public function activeStudentsByMobile(array $mobiles): Collection
    {
        $mobiles = array_values(array_unique(array_filter($mobiles, fn (string $mobile): bool => $this->plainTen($mobile) !== null)));

        $grouped = collect($mobiles)->mapWithKeys(
            fn (string $mobile): array => [$mobile => collect()],
        );

        if ($mobiles === []) {
            return $grouped;
        }

        $wanted = array_fill_keys($mobiles, true);

        Student::query()
            ->with('activeEnrollment')
            ->where(function ($query) use ($mobiles): void {
                $query->whereIn('mobile', $mobiles)
                    ->orWhereIn('alternate_mobile', $mobiles);
            })
            ->orderBy('id')
            ->get()
            ->each(function (Student $student) use ($grouped, $wanted): void {
                foreach ([$student->mobile, $student->alternate_mobile] as $value) {
                    $number = $this->plainTen($value);

                    if ($number === null || ! isset($wanted[$number])) {
                        continue;
                    }

                    $grouped[$number]->push($student);
                }
            });

        return $grouped;
    }

    public function numberIsShared(?string $mobile): bool
    {
        $ten = $this->plainTen($mobile);

        return $ten !== null && isset($this->sharedNumberSet()[$ten]);
    }

    public function namesMatch(string $left, string $right): bool
    {
        $left = $this->compactName($left);
        $right = $this->compactName($right);

        return $left !== '' && $left === $right;
    }

    public function compactName(string $name): string
    {
        $name = mb_strtolower(trim($name));
        $compact = preg_replace('/[^\p{L}\p{N}]+/u', '', $name);

        return $compact ?? '';
    }

    public function plainTen(?string $mobile): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $mobile) ?? '';

        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            $digits = substr($digits, 2);
        }

        if (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        }

        return preg_match('/^[6-9]\d{9}$/', $digits) ? $digits : null;
    }

    /**
     * @return Collection<int, Student>
     */
    protected function peopleWithNumber(string $mobile, bool $onlyTrashed): Collection
    {
        $query = $onlyTrashed ? Student::onlyTrashed() : Student::query();

        return $query
            ->with('activeEnrollment')
            ->where(function ($query) use ($mobile): void {
                $query->where('mobile', $mobile)
                    ->orWhere('alternate_mobile', $mobile);
            })
            ->orderBy('id')
            ->get();
    }

    /**
     * @return array<string, true>
     */
    protected function sharedNumberSet(): array
    {
        return once(function (): array {
            $counts = [];

            Student::query()
                ->get(['id', 'mobile', 'alternate_mobile'])
                ->each(function (Student $student) use (&$counts): void {
                    $seenOnStudent = [];

                    foreach ([$student->mobile, $student->alternate_mobile] as $value) {
                        $ten = $this->plainTen($value);

                        if ($ten === null || isset($seenOnStudent[$ten])) {
                            continue;
                        }

                        $seenOnStudent[$ten] = true;
                        $counts[$ten] = ($counts[$ten] ?? 0) + 1;
                    }
                });

            $shared = [];

            foreach ($counts as $number => $count) {
                if ($count > 1) {
                    $shared[$number] = true;
                }
            }

            return $shared;
        });
    }
}
