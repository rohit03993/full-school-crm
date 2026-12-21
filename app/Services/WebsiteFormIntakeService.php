<?php

namespace App\Services;

use App\Enums\CourseStatus;
use App\Enums\Gender;
use App\Enums\LeadSource;
use App\Enums\LeadTagKind;
use App\Enums\StudentStatus;
use App\Enums\VisitStatus;
use App\Models\Course;
use App\Models\Enquiry;
use App\Models\LeadTag;
use App\Models\Student;
use App\Models\Visit;
use App\Models\WebsiteForm;
use App\Models\WebsiteFormSubmission;
use App\Support\CrmCacheInvalidator;
use App\Support\DefaultCourse;
use App\Support\UttarPradeshCities;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WebsiteFormIntakeService
{
    public function __construct(
        protected EnquiryService $enquiries,
        protected WhatsAppLiveCampaignService $campaigns,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     * @return array{enquiry: Enquiry, submission: WebsiteFormSubmission}
     */
    public function accept(WebsiteForm $form, array $payload): array
    {
        $answers = $this->answers($payload);
        $name = trim((string) ($answers[$form->name_field] ?? ''));
        $mobile = $this->mobile((string) ($answers[$form->mobile_field] ?? ''));

        if ($name === '') {
            throw ValidationException::withMessages([
                $form->name_field => 'The '.$form->name_field.' field is required.',
            ]);
        }

        if ($mobile === null) {
            throw ValidationException::withMessages([
                $form->mobile_field => 'A valid 10-digit mobile number is required.',
            ]);
        }

        $parentField = trim((string) $form->parent_field);
        $parent = $parentField !== '' ? trim((string) ($answers[$parentField] ?? '')) : '';
        $details = $this->stepDetails($form, $answers);

        $saved = DB::transaction(function () use ($form, $answers, $name, $mobile, $parent, $details): array {
            $existingStudent = app(StudentMobileService::class)->findSamePerson(
                $mobile,
                $name,
                fatherName: $parent !== '' ? $parent : null,
                restoreIfTrashed: true,
            );
            $existingEnquiry = $existingStudent instanceof Student
                ? $existingStudent->enquiries()->latest()->first()
                : null;

            if ($existingStudent instanceof Student && $existingEnquiry instanceof Enquiry) {
                $note = $this->note($form, $answers, $mobile);
                $isNonEnrolled = $existingStudent->status !== StudentStatus::Enrolled
                    && $existingStudent->activeEnrollment()->doesntExist();

                if ($isNonEnrolled && ($existingStudent->is_call_blocked || $existingEnquiry->latest_visit_status?->isClosed())) {
                    $customData = is_array($existingStudent->custom_data) ? $existingStudent->custom_data : [];
                    $customData['lead_reopened_at'] = now()->toIso8601String();
                    $customData['lead_reopened_reason'] = 'New website form submission: '.$form->name;

                    $existingStudent->forceFill([
                        'is_call_blocked' => false,
                        'call_blocked_reason' => null,
                        'call_blocked_at' => null,
                        'next_call_followup_at' => now(),
                        'custom_data' => $customData,
                    ])->save();

                    $existingEnquiry->forceFill([
                        'latest_visit_status' => VisitStatus::NotCalled,
                    ])->save();
                }

                Visit::query()->create([
                    'student_id' => $existingStudent->id,
                    'enquiry_id' => $existingEnquiry->id,
                    'visit_date' => now()->toDateString(),
                    'staff_user_id' => null,
                    'discussion_summary' => $note,
                    'remarks' => Visit::NON_CAMPUS_LEAD_REMARKS,
                    'status' => $existingEnquiry->latest_visit_status ?? VisitStatus::NotCalled,
                ]);

                $this->saveClassTag($existingEnquiry, $details['class_name']);

                $submission = $form->submissions()->create([
                    'enquiry_id' => $existingEnquiry->id,
                    'payload' => $answers,
                    'whatsapp_status' => 'skipped',
                ]);

                CrmCacheInvalidator::afterEnquiryChange($existingEnquiry->meeting_with_user_id);

                return ['enquiry' => $existingEnquiry, 'submission' => $submission];
            }

            $enquiry = $this->enquiries->create([
                'name' => $name,
                'mobile' => $mobile,
                'father_name' => $parent !== '' ? $parent : null,
                'message' => $this->note($form, $answers, $mobile),
                ...$details['lead'],
            ], null, LeadSource::Website);

            $enquiry->forceFill(['website_form_id' => $form->id])->save();
            $this->saveClassTag($enquiry, $details['class_name']);

            $submission = $form->submissions()->create([
                'enquiry_id' => $enquiry->id,
                'payload' => $answers,
                'whatsapp_status' => 'skipped',
            ]);

            return ['enquiry' => $enquiry, 'submission' => $submission];
        });

        try {
            $whatsapp = $this->sendWhatsapp($form, $answers, $mobile, $name);
        } catch (\Throwable $exception) {
            $whatsapp = [
                'status' => 'failed',
                'error' => $exception->getMessage(),
                'message_id' => null,
            ];
        }
        $saved['submission']->update([
            'whatsapp_status' => $whatsapp['status'],
            'whatsapp_error' => $whatsapp['error'],
            'message_id' => $whatsapp['message_id'],
        ]);

        return [
            'enquiry' => $saved['enquiry']->fresh(['student']),
            'submission' => $saved['submission']->fresh(),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    protected function answers(array $payload): array
    {
        if (isset($payload['fields']) && is_array($payload['fields'])) {
            return $payload['fields'];
        }

        unset($payload['apiKey'], $payload['fields']);

        return $payload;
    }

    protected function mobile(string $value): ?string
    {
        $digits = preg_replace('/\D+/', '', $value) ?? '';

        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            $digits = substr($digits, 2);
        }

        if (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        }

        return preg_match('/^[6-9]\d{9}$/', $digits) === 1 ? $digits : null;
    }

    /**
     * A one-by-one form also stores gender, city, and class on the lead.
     * The one-page form does not use this.
     *
     * @param  array<string, mixed>  $answers
     * @return array{lead: array<string, mixed>, class_name: ?string}
     */
    protected function stepDetails(WebsiteForm $form, array $answers): array
    {
        $empty = ['lead' => [], 'class_name' => null];

        if (! $form->asksOneByOne()) {
            return $empty;
        }

        $lead = [];
        $className = null;

        foreach ($form->questions() as $question) {
            $value = trim((string) ($answers[$question['key']] ?? ''));

            if ($value === '') {
                continue;
            }

            $kind = $form->questionKind($question);

            if ($kind === 'gender') {
                $gender = $this->gender($value);

                if ($gender !== null) {
                    $lead['gender'] = $gender->value;
                }
            }

            if ($kind === 'city') {
                $lead['city'] = $value;

                if (in_array($value, UttarPradeshCities::names(), true)) {
                    $lead['state'] = 'Uttar Pradesh';
                }
            }

            if ($kind === 'class') {
                $className = $value;
                $course = Course::query()
                    ->where('name', $value)
                    ->where('status', CourseStatus::Active)
                    ->orderBy('id')
                    ->first();
                $lead['course_id'] = $course?->id ?? DefaultCourse::undecided()->id;
            }
        }

        return ['lead' => $lead, 'class_name' => $className];
    }

    protected function gender(string $value): ?Gender
    {
        $gender = Gender::tryFrom(strtolower($value));

        if ($gender !== null) {
            return $gender;
        }

        foreach (Gender::cases() as $case) {
            if (strcasecmp($case->label(), $value) === 0) {
                return $case;
            }
        }

        return null;
    }

    protected function saveClassTag(Enquiry $enquiry, ?string $className): void
    {
        if ($className === null || $className === '') {
            return;
        }

        $tag = LeadTag::query()->firstOrCreate(
            [
                'kind' => LeadTagKind::ClassName->value,
                'name_key' => mb_strtolower($className),
            ],
            [
                'name' => $className,
            ],
        );

        $enquiry->update(['lead_class_tag_id' => $tag->id]);
    }

    /**
     * @param  array<string, mixed>  $answers
     */
    protected function note(WebsiteForm $form, array $answers, string $mobile): string
    {
        $lines = ['Online form: '.$form->name];
        $skip = array_filter([$form->name_field, $form->mobile_field]);

        foreach ($answers as $key => $value) {
            if (! is_string($key) || in_array($key, $skip, true)) {
                continue;
            }

            if (is_array($value)) {
                $value = implode(', ', array_map('strval', $value));
            }

            $text = trim((string) $value);

            if ($text === '') {
                continue;
            }

            $lines[] = $key.': '.$text;
        }

        $lines[] = 'Mobile: '.$mobile;

        return implode("\n", $lines);
    }

    /**
     * @param  array<string, mixed>  $answers
     * @return array{status: string, error: ?string, message_id: ?string}
     */
    protected function sendWhatsapp(WebsiteForm $form, array $answers, string $mobile, string $name): array
    {
        if (! $form->whatsapp_enabled) {
            return ['status' => 'skipped', 'error' => null, 'message_id' => null];
        }

        $campaign = $form->campaign;

        if ($campaign === null || ! $campaign->isLive()) {
            return [
                'status' => 'failed',
                'error' => 'WhatsApp is on for this form, but the chosen campaign is not live.',
                'message_id' => null,
            ];
        }

        $params = [];

        foreach ($form->template_fields ?? [] as $field) {
            $params[] = trim((string) ($answers[$field] ?? ''));
        }

        $result = $this->campaigns->trigger($campaign, $mobile, $name, $params);

        if (($result['status'] ?? '') !== 'success') {
            return [
                'status' => 'failed',
                'error' => (string) ($result['error'] ?? 'WhatsApp send failed.'),
                'message_id' => null,
            ];
        }

        return [
            'status' => 'sent',
            'error' => null,
            'message_id' => isset($result['message_id']) ? (string) $result['message_id'] : null,
        ];
    }
}
