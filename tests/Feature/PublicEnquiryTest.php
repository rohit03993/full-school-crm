<?php

namespace Tests\Feature;

use App\Enums\CourseStatus;
use App\Enums\LeadTagKind;
use App\Models\Course;
use App\Models\Enquiry;
use App\Models\LeadTag;
use App\Models\Setting;
use App\Models\Student;
use App\Models\WebsiteForm;
use App\Services\MetaWhatsAppService;
use App\Support\ContactWebsiteForm;
use App\Support\EnquiryFormClassOptions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Mockery;
use Tests\TestCase;

class PublicEnquiryTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_contact_page_asks_one_question_first(): void
    {
        $this->get(route('contact'))
            ->assertOk()
            ->assertSeeInOrder([
                'WhatsApp number?',
                "What is the student's name?",
            ])
            ->assertSee('1 of 6')
            ->assertSee('I agree to the terms and conditions')
            ->assertDontSee('Enquire Now')
            ->assertDontSee('Visit or call')
            ->assertDontSee('Home');
    }

    public function test_public_enquiry_creates_student_enquiry_and_visit(): void
    {
        $course = Course::query()->create([
            'name' => 'Diploma in Computer Applications',
            'code' => 'TEST-DIP',
            'programme_category' => 'coaching',
            'duration' => 6,
            'duration_type' => 'months',
            'fee' => 0,
            'status' => CourseStatus::Active,
        ]);

        $this->createBatchForCourse($course);
        $this->useClass($course->name);

        $response = $this->post(route('contact.enquiry'), $this->enquiryPayload([
            'student_name' => 'Rahul Sharma',
            'parent_name' => 'Mr Sharma',
            'mobile' => '9876543210',
            'course' => $course->name,
        ]));

        $response->assertRedirect(route('contact'));
        $response->assertSessionHas('enquiry_success');

        $this->assertDatabaseCount('students', 1);
        $this->assertDatabaseCount('enquiries', 1);
        $this->assertDatabaseCount('visits', 1);

        $enquiry = Enquiry::query()->first();
        $this->assertStringStartsWith('CRM-ENQ-', $enquiry->enquiry_number);

        $student = Student::query()->first();
        $this->assertSame('9876543210', $student->mobile);
        $this->assertNotNull($student->portal_password);
    }

    public function test_existing_mobile_reuses_student_without_creating_second_enquiry(): void
    {
        $course = Course::query()->create([
            'name' => 'Class 12 Science',
            'code' => 'TEST-BSC',
            'programme_category' => 'school',
            'duration' => 3,
            'duration_type' => 'years',
            'fee' => 0,
            'status' => CourseStatus::Active,
        ]);

        $this->createBatchForCourse($course);
        $this->useClass($course->name);

        $payload = $this->enquiryPayload([
            'student_name' => 'Priya Singh',
            'parent_name' => 'Mr Singh',
            'mobile' => '9123456789',
            'gender' => 'Female',
            'course' => $course->name,
        ]);

        $this->post(route('contact.enquiry'), $payload)->assertRedirect(route('contact'));

        $this->post(route('contact.enquiry'), $payload)
            ->assertRedirect(route('contact'))
            ->assertSessionHas('enquiry_success');

        $this->assertDatabaseCount('students', 1);
        $this->assertDatabaseCount('enquiries', 1);
    }

    public function test_public_enquiry_rejects_course_hidden_from_website(): void
    {
        $course = Course::query()->create([
            'name' => 'Internal Programme',
            'code' => 'INT-001',
            'programme_category' => 'coaching',
            'duration' => 6,
            'duration_type' => 'months',
            'fee' => 10000,
            'status' => CourseStatus::Active,
            'show_on_website' => false,
        ]);

        $this->post(route('contact.enquiry'), $this->enquiryPayload([
            'student_name' => 'Hidden Course Lead',
            'parent_name' => 'Parent',
            'mobile' => '9876543211',
            'course' => $course->name,
        ]))->assertSessionHasErrors('answers.course_or_class');

        $this->assertDatabaseCount('students', 0);
        $this->assertDatabaseCount('enquiries', 0);
    }

    public function test_public_enquiry_matches_student_by_alternate_mobile(): void
    {
        $course = Course::query()->create([
            'name' => 'Visible Programme',
            'code' => 'VIS-002',
            'programme_category' => 'school',
            'duration' => 1,
            'duration_type' => 'years',
            'fee' => 5000,
            'status' => CourseStatus::Active,
            'show_on_website' => true,
        ]);

        $this->createBatchForCourse($course);
        $this->useClass($course->name);

        $existing = Student::query()->create([
            'name' => 'Existing Student',
            'father_name' => 'Parent',
            'mobile' => '9111111111',
            'alternate_mobile' => '9222222222',
            'status' => \App\Enums\StudentStatus::Enquiry,
        ]);

        $this->post(route('contact.enquiry'), $this->enquiryPayload([
            'student_name' => 'Existing Student',
            'parent_name' => 'Parent',
            'mobile' => '9222222222',
            'course' => $course->name,
        ]))->assertRedirect(route('contact'));

        $this->assertDatabaseCount('students', 1);
        $this->assertSame($existing->id, Enquiry::query()->first()->student_id);
    }

    public function test_a_school_can_offer_its_own_course_or_class_on_the_contact_form(): void
    {
        Setting::setValue(EnquiryFormClassOptions::SETTING_KEY, ['Class 8', 'Class 9'], 'contact');
        Setting::flushValueCache();

        $this->post(route('contact.enquiry'), $this->enquiryPayload([
            'student_name' => 'Aman Verma',
            'parent_name' => 'Suresh Verma',
            'mobile' => '9811111111',
            'course' => 'Class 8',
            'city' => 'Lucknow',
        ]))->assertRedirect(route('contact'));

        $student = Student::query()->where('mobile', '9811111111')->first();
        $enquiry = Enquiry::query()->first();

        $this->assertNotNull($student);
        $this->assertSame('Aman Verma', $student->name);
        $this->assertSame('Suresh Verma', $student->father_name);
        $this->assertSame('Lucknow', $student->city);
        $this->assertSame('Uttar Pradesh', $student->state);
        $this->assertNull($student->date_of_birth);
        $this->assertSame(
            'Class 8',
            LeadTag::query()->where('kind', LeadTagKind::ClassName)->whereKey($enquiry->lead_class_tag_id)->value('name'),
        );
    }

    public function test_a_city_outside_uttar_pradesh_is_rejected(): void
    {
        Setting::setValue(EnquiryFormClassOptions::SETTING_KEY, ['Class 8'], 'contact');
        Setting::flushValueCache();

        $this->post(route('contact.enquiry'), $this->enquiryPayload([
            'student_name' => 'Aman Verma',
            'parent_name' => 'Suresh Verma',
            'mobile' => '9811111111',
            'course' => 'Class 8',
            'city' => 'Delhi',
        ]))->assertSessionHasErrors('answers.city');

        $this->assertDatabaseCount('students', 0);
    }

    public function test_the_whatsapp_number_must_be_verified_before_the_enquiry_is_saved(): void
    {
        Setting::setValue('meta_whatsapp.enabled', '1', 'meta_whatsapp');
        Setting::setValue('meta_whatsapp.otp_template_name', 'login_otp', 'meta_whatsapp');
        Setting::setValue('meta_whatsapp.otp_template_language', 'en', 'meta_whatsapp');
        Setting::flushValueCache();

        $meta = Mockery::mock(MetaWhatsAppService::class);
        $meta->shouldReceive('isConfigured')->andReturn(true);
        $meta->shouldReceive('sendAuthenticationOtp')
            ->once()
            ->andReturnUsing(function (string $phone, string $otp) {
                Cache::put('test_contact_otp', $otp, 60);

                return ['status' => 'success', 'message_id' => 'wamid.contact'];
            });
        $this->app->instance(MetaWhatsAppService::class, $meta);

        $this->post(route('contact.enquiry'), $this->enquiryPayload([
            'mobile' => '9876543210',
        ]))->assertSessionHasErrors('mobile');

        $this->assertDatabaseCount('students', 0);

        $this->postJson(route('api.website-forms.otp', ContactWebsiteForm::SLUG), [
            'phone' => '9876543210',
        ])->assertOk();

        $this->postJson(route('api.website-forms.otp.check', ContactWebsiteForm::SLUG), [
            'phone' => '9876543210',
            'otp' => (string) Cache::get('test_contact_otp'),
        ])->assertOk();

        $this->post(route('contact.enquiry'), $this->enquiryPayload([
            'student_name' => 'Rahul Sharma',
            'mobile' => '9876543210',
        ]))->assertRedirect(route('contact'));

        $this->assertSame('9876543210', Student::query()->value('mobile'));
    }

    /**
     * @param  array{student_name?: string, parent_name?: string, mobile?: string, gender?: string, course?: string, city?: string}  $overrides
     * @return array<string, mixed>
     */
    protected function enquiryPayload(array $overrides = []): array
    {
        return [
            'student_name' => $overrides['student_name'] ?? 'Rahul Sharma',
            'parent_name' => $overrides['parent_name'] ?? 'Mr Sharma',
            'mobile' => $overrides['mobile'] ?? '9876543210',
            'terms' => '1',
            'answers' => [
                'gender' => $overrides['gender'] ?? 'Male',
                'course_or_class' => $overrides['course'] ?? 'Class 8',
                'city' => $overrides['city'] ?? 'Agra',
            ],
        ];
    }

    protected function useClass(string $name): void
    {
        ContactWebsiteForm::form()->update([
            'extra_fields' => WebsiteForm::questionsFromText("Gender | Male, Female, Other\nCourse or class | {$name}\nCity"),
        ]);
    }
}
