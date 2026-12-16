<?php

namespace App\Support;

use App\Models\WebsiteForm;
use Illuminate\Validation\Rule;

class WebsiteFormAnswers
{
    /**
     * @return array<string, list<mixed>>
     */
    public static function rules(WebsiteForm $form): array
    {
        $rules = [
            'student_name' => ['required', 'string', 'max:120'],
            'mobile' => ['required', 'string', 'max:20'],
        ];

        if (filled($form->parent_field)) {
            $rules['parent_name'] = ['required', 'string', 'max:120'];
        }

        foreach ($form->questions() as $question) {
            $rule = ['required', 'string', 'max:120'];
            $options = $form->choiceOptions($question);

            if ($options !== []) {
                $rule[] = Rule::in($options);
            }

            $rules['answers.'.$question['key']] = $rule;
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public static function attributes(WebsiteForm $form): array
    {
        $attributes = [
            'student_name' => "student's name",
            'mobile' => 'mobile number',
        ];

        if (filled($form->parent_field)) {
            $attributes['parent_name'] = "parent's name";
        }

        foreach ($form->questions() as $question) {
            $attributes['answers.'.$question['key']] = $question['label'];
        }

        return $attributes;
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    public static function payload(WebsiteForm $form, array $validated): array
    {
        $payload = [
            $form->name_field => $validated['student_name'],
            $form->mobile_field => $validated['mobile'],
        ];

        if (filled($form->parent_field)) {
            $payload[$form->parent_field] = $validated['parent_name'];
        }

        foreach ($form->questions() as $question) {
            $payload[$question['key']] = $validated['answers'][$question['key']] ?? '';
        }

        return $payload;
    }
}
