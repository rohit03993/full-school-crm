<?php

namespace App\Support;

use App\Enums\CourseStatus;
use App\Models\Course;
use App\Models\Setting;

class EnquiryFormClassOptions
{
    public const SETTING_KEY = 'site.enquiry_class_options';

    /**
     * @return list<string>
     */
    public static function saved(): array
    {
        $raw = Setting::getValue(self::SETTING_KEY, []);

        if (! is_array($raw)) {
            return [];
        }

        return self::clean($raw);
    }

    /**
     * Names the school typed on Website content.
     * An empty list means the contact form uses classes already shown on the website.
     *
     * @param  array<int, mixed>  $rows
     * @return list<string>
     */
    public static function clean(array $rows): array
    {
        $names = [];

        foreach ($rows as $row) {
            $name = is_array($row) ? (string) ($row['name'] ?? '') : (string) $row;
            $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '');

            if ($name === '' || in_array($name, $names, true)) {
                continue;
            }

            $names[] = $name;
        }

        return $names;
    }

    /**
     * @return list<array{name: string}>
     */
    public static function formRows(): array
    {
        return array_map(
            fn (string $name): array => ['name' => $name],
            self::saved(),
        );
    }

    /**
     * @return array<string, string>
     */
    public static function choices(): array
    {
        $saved = self::saved();

        if ($saved !== []) {
            return array_combine($saved, $saved);
        }

        return InstituteProfile::publicCoursesQuery(Course::query())
            ->orderBy('name')
            ->get()
            ->mapWithKeys(fn (Course $course): array => [(string) $course->id => $course->name])
            ->all();
    }

    public static function isAllowed(string $value): bool
    {
        return array_key_exists($value, self::choices());
    }

    public static function courseIdFor(string $value): int
    {
        if (self::saved() === [] && ctype_digit($value)) {
            return (int) $value;
        }

        $match = Course::query()
            ->where('name', $value)
            ->where('status', CourseStatus::Active)
            ->orderBy('id')
            ->first();

        return $match?->id ?? DefaultCourse::undecided()->id;
    }

    public static function classNameFor(string $value): ?string
    {
        if (self::saved() === []) {
            return null;
        }

        return $value;
    }
}
