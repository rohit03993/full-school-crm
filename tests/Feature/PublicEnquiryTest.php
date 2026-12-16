<?php

namespace Tests\Feature;

use App\Enums\CourseStatus;
use App\Enums\Gender;
use App\Enums\LeadTagKind;
use App\Models\Course;
use App\Models\Enquiry;
use App\Models\LeadTag;
use App\Models\Setting;
use App\Models\Student;
use App\Support\EnquiryFormClassOptions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicEnquiryTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_contact_page_asks_one_question_first(): void
    {
        $this->get(route('contact'))
            ->assertOk()
            ->assertSee('What is the student\'s name?', false)
            ->assertSee('1 of 6')
            ->assertSee('WhatsApp number?', false);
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

        $response = $this->post(route('contact.enquiry'), [
            'name' => 'Rahul Sharma',
            'father_name' => 'Mr Sharma',
            'mobile' => '9876543210',
            'email' => 'rahul@example.com',
            'date_of_birth' => '2000-05-15',
            'gender' => Gender::Male->value,
            'course_id' => $course->id,
            'city' => 'Agra',
            'message' => 'Interested in admission',
        ]);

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

        $payload = [
            'name' => 'Priya Singh',
            'father_name' => 'Mr Singh',
            'mobile' => '9123456789',
            'date_of_birth' => '1999-01-10',
            'gender' => Gender::Female->value,
            'course_id' => $course->id,
        ];

        $this->post(route('contact.enquiry'), $payload)->assertRedirect(route('contact'));

        $this->post(route('contact.enquiry'), $payload)
            ->assertSessionHasErrors('mobile');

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

        $this->post(route('contact.enquiry'), [
            'name' => 'Hidden Course Lead',
            'father_name' => 'Parent',
            'mobile' => '9876543211',
            'date_of_birth' => '2000-05-15',
            'gender' => Gender::Male->value,
            'course_id' => $course->id,
        ])->assertSessionHasErrors('course_choice');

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

        $existing = Student::query()->create([
            'name' => 'Existing Student',
            'father_name' => 'Parent',
            'mobile' => '9111111111',
            'alternate_mobile' => '9222222222',
            'status' => \App\Enums\StudentStatus::Enquiry,
        ]);

        $this->post(route('contact.enquiry'), [
            'name' => 'Existing Student',
            'father_name' => 'Parent',
            'mobile' => '9222222222',
            'date_of_birth' => '2000-05-15',
            'gender' => Gender::Male->value,
            'course_id' => $course->id,
        ])->assertRedirect(route('contact'));

        $this->assertDatabaseCount('students', 1);
        $this->assertSame($existing->id, Enquiry::query()->first()->student_id);
    }

    public function test_a_school_can_offer_its_own_course_or_class_on_the_contact_form(): void
    {
        Setting::setValue(EnquiryFormClassOptions::SETTING_KEY, ['Class 8', 'Class 9'], 'contact');
        Setting::flushValueCache();

        $this->post(route('contact.enquiry'), [
            'name' => 'Aman Verma',
            'father_name' => 'Suresh Verma',
            'mobile' => '9811111111',
            'gender' => Gender::Male->value,
            'course_choice' => 'Class 8',
            'city' => 'Lucknow',
        ])->assertRedirect(route('contact'));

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

        $this->post(route('contact.enquiry'), [
            'name' => 'Aman Verma',
            'father_name' => 'Suresh Verma',
            'mobile' => '9811111111',
            'gender' => Gender::Male->value,
            'course_choice' => 'Class 8',
            'city' => 'Delhi',
        ])->assertSessionHasErrors('city');

        $this->assertDatabaseCount('students', 0);
    }
}
