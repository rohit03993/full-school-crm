<?php

namespace App\Http\Requests;

use App\Enums\Gender;
use App\Support\EnquiryFormClassOptions;
use App\Support\UttarPradeshCities;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePublicEnquiryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (blank($this->input('course_choice')) && filled($this->input('course_id'))) {
            $this->merge([
                'course_choice' => (string) $this->input('course_id'),
            ]);
        }

        if (blank($this->input('city'))) {
            $this->merge([
                'city' => UttarPradeshCities::DEFAULT,
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'father_name' => ['required', 'string', 'max:255'],
            'mobile' => ['required', 'regex:/^[6-9]\d{9}$/'],
            'email' => ['nullable', 'email', 'max:255'],
            'date_of_birth' => ['nullable', 'date', 'before:today', 'after:1950-01-01'],
            'gender' => ['required', Rule::enum(Gender::class)],
            'course_choice' => [
                'required',
                'string',
                'max:100',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! EnquiryFormClassOptions::isAllowed((string) $value)) {
                        $fail('Please select a course or class.');
                    }
                },
            ],
            'city' => ['required', 'string', Rule::in(UttarPradeshCities::names())],
            'message' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'student name',
            'father_name' => 'guardian name',
            'mobile' => 'WhatsApp mobile number',
            'course_choice' => 'course or class',
            'city' => 'city',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'mobile.regex' => 'Please enter a valid 10-digit WhatsApp mobile number.',
            'city.in' => 'Please select a city in Uttar Pradesh.',
        ];
    }
}
