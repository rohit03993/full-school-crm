<?php

namespace App\Support;

use App\Enums\WebsiteFormStatus;
use App\Models\Course;
use App\Models\WebsiteForm;

class ContactWebsiteForm
{
    public const SLUG = 'contact-page';

    public static function form(): WebsiteForm
    {
        $form = WebsiteForm::query()->where('is_contact_page', true)->first();

        if ($form instanceof WebsiteForm) {
            return $form;
        }

        $form = WebsiteForm::query()->where('slug', self::SLUG)->first();

        if ($form instanceof WebsiteForm) {
            $form->update([
                'is_contact_page' => true,
                'asks_one_by_one' => true,
                'status' => WebsiteFormStatus::Active,
            ]);

            return $form->fresh();
        }

        return WebsiteForm::query()->create([
            'name' => 'Contact page',
            'slug' => self::SLUG,
            'status' => WebsiteFormStatus::Active,
            'name_field' => 'name',
            'mobile_field' => 'mobile',
            'parent_field' => 'parent_name',
            'asks_one_by_one' => true,
            'is_contact_page' => true,
            'extra_fields' => WebsiteForm::questionsFromText(self::questionLines()),
            'whatsapp_enabled' => false,
        ]);
    }

    protected static function questionLines(): string
    {
        $classes = EnquiryFormClassOptions::saved();

        if ($classes === []) {
            $classes = InstituteProfile::publicCoursesQuery(Course::query())
                ->orderBy('name')
                ->pluck('name')
                ->map(fn ($name): string => trim((string) $name))
                ->filter()
                ->values()
                ->all();
        }

        if ($classes === []) {
            $classes = ['Class 8', 'Class 9', 'Class 10'];
        }

        $classes = array_slice($classes, 0, 30);

        return "Gender | Male, Female, Other\nCourse or class | ".implode(', ', $classes)."\nCity";
    }
}
