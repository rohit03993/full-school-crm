<?php

namespace Tests\Feature;

use App\Enums\CourseStatus;
use App\Enums\Gender;
use App\Enums\LeadTagKind;
use App\Enums\WebsiteFormStatus;
use App\Enums\WhatsAppLiveCampaignStatus;
use App\Models\Course;
use App\Models\Enquiry;
use App\Models\MetaWhatsAppTemplate;
use App\Models\WebsiteForm;
use App\Models\WhatsAppLiveCampaign;
use App\Services\WhatsAppLiveCampaignService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class PublicWebsiteFormTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_open_form_saves_the_lead_from_the_public_link(): void
    {
        $form = $this->form();

        $this->get(route('website-forms.show', $form->slug))
            ->assertOk()
            ->assertSee('Current class')
            ->assertSee('Area or PIN code')
            ->assertDontSee('id="step-form"', false);

        $this->post(route('website-forms.store', $form->slug), [
            'parent_name' => 'Rohit Sharma',
            'student_name' => 'Aarav Sharma',
            'mobile' => '9876543210',
            'answers' => [
                'current_class' => 'Class 5',
                'area_or_pin_code' => 'Rohta 282009',
            ],
        ])->assertRedirect(route('website-forms.show', $form->slug));

        $enquiry = Enquiry::query()->where('website_form_id', $form->id)->first();

        $this->assertNotNull($enquiry);
        $this->assertSame('Aarav Sharma', $enquiry->student->name);
        $this->assertSame('Rohit Sharma', $enquiry->student->father_name);
        $this->assertSame('9876543210', $enquiry->student->mobile);
        $this->assertStringContainsString('Class 5', (string) $enquiry->visits()->value('discussion_summary'));
        $this->assertStringContainsString('Rohta 282009', (string) $enquiry->visits()->value('discussion_summary'));
    }

    public function test_a_one_by_one_form_saves_the_lead_and_sends_the_whatsapp_message(): void
    {
        $course = Course::query()->create([
            'name' => 'Class 8',
            'code' => 'TEST-CLASS-8',
            'programme_category' => 'coaching',
            'duration' => 12,
            'duration_type' => 'months',
            'fee' => 0,
            'status' => CourseStatus::Active,
        ]);
        $template = MetaWhatsAppTemplate::query()->create([
            'name' => 'enquiry_reply',
            'language' => 'en',
            'status' => 'APPROVED',
            'param_count' => 1,
            'body' => 'Hello {{1}}',
            'is_active' => true,
            'synced_at' => now(),
        ]);
        $campaign = WhatsAppLiveCampaign::query()->create([
            'name' => 'enquiry_reply',
            'meta_whatsapp_template_id' => $template->id,
            'status' => WhatsAppLiveCampaignStatus::Live,
            'went_live_at' => now(),
        ]);
        $form = WebsiteForm::query()->create([
            'name' => 'Contact enquiry',
            'slug' => 'contact-enquiry',
            'status' => WebsiteFormStatus::Active,
            'name_field' => 'name',
            'mobile_field' => 'mobile',
            'parent_field' => 'parent_name',
            'asks_one_by_one' => true,
            'extra_fields' => WebsiteForm::questionsFromText("Gender | Male, Female, Other\nCourse or class | Class 8, Class 9\nCity"),
            'whatsapp_enabled' => true,
            'whatsapp_live_campaign_id' => $campaign->id,
        ]);

        $messages = Mockery::mock(WhatsAppLiveCampaignService::class);
        $messages->shouldReceive('trigger')->once()->andReturn([
            'status' => 'success',
            'message_id' => 'wamid.step',
        ]);
        $this->app->instance(WhatsAppLiveCampaignService::class, $messages);

        $this->get(route('website-forms.show', $form->slug))
            ->assertOk()
            ->assertSee("What is the student's name?")
            ->assertSee('1 of 6')
            ->assertSee('WhatsApp number?')
            ->assertSee('Agra');

        $this->post(route('website-forms.store', $form->slug), [
            'parent_name' => 'Rohit Sharma',
            'student_name' => 'Aarav Sharma',
            'mobile' => '9876543210',
            'answers' => [
                'gender' => 'Male',
                'course_or_class' => 'Class 8',
                'city' => 'Agra',
            ],
        ])->assertRedirect(route('website-forms.show', $form->slug));

        $enquiry = Enquiry::query()->where('website_form_id', $form->id)->first();

        $this->assertNotNull($enquiry);
        $this->assertSame('Aarav Sharma', $enquiry->student->name);
        $this->assertSame('Rohit Sharma', $enquiry->student->father_name);
        $this->assertSame('9876543210', $enquiry->student->mobile);
        $this->assertSame(Gender::Male, $enquiry->student->gender);
        $this->assertSame('Agra', $enquiry->student->city);
        $this->assertSame('Uttar Pradesh', $enquiry->student->state);
        $this->assertSame($course->id, $enquiry->course_id);
        $this->assertSame(LeadTagKind::ClassName, $enquiry->classTag->kind);
        $this->assertSame('Class 8', $enquiry->classTag->name);
        $this->assertDatabaseHas('website_form_submissions', [
            'website_form_id' => $form->id,
            'enquiry_id' => $enquiry->id,
            'whatsapp_status' => 'sent',
            'message_id' => 'wamid.step',
        ]);
    }

    public function test_question_rows_keep_the_old_key_and_a_blank_city_list(): void
    {
        $questions = WebsiteForm::questionsFromRows([
            ['key' => 'course_or_class', 'label' => 'Course or class', 'options' => ['Class 10th JEE', 'Class 11', 'Target']],
            ['label' => 'City', 'options' => []],
            ['label' => 'City', 'options' => ['Agra']],
        ], ['name', 'mobile', 'parent_name']);

        $this->assertSame('course_or_class', $questions[0]['key']);
        $this->assertSame(['Class 10th JEE', 'Class 11', 'Target'], $questions[0]['options']);
        $this->assertSame('city', $questions[1]['key']);
        $this->assertSame([], $questions[1]['options']);
        $this->assertSame('city_2', $questions[2]['key']);
    }

    public function test_a_closed_form_does_not_save_a_lead(): void
    {
        $form = $this->form(WebsiteFormStatus::Draft);

        $this->get(route('website-forms.show', $form->slug))
            ->assertOk()
            ->assertSee('Registration is not open');

        $this->post(route('website-forms.store', $form->slug), [
            'parent_name' => 'Rohit Sharma',
            'student_name' => 'Aarav Sharma',
            'mobile' => '9876543210',
        ])->assertOk()->assertSee('Registration is not open');

        $this->assertSame(0, Enquiry::query()->count());
    }

    public function test_a_honeypot_submission_does_not_save_a_lead(): void
    {
        $form = $this->form();

        $this->post(route('website-forms.store', $form->slug), [
            'company' => 'spam',
            'parent_name' => 'Rohit Sharma',
            'student_name' => 'Aarav Sharma',
            'mobile' => '9876543210',
            'answers' => [
                'current_class' => 'Class 5',
                'area_or_pin_code' => 'Rohta',
            ],
        ])->assertRedirect(route('website-forms.show', $form->slug));

        $this->assertSame(0, Enquiry::query()->count());
    }

    protected function form(WebsiteFormStatus $status = WebsiteFormStatus::Active): WebsiteForm
    {
        return WebsiteForm::query()->create([
            'name' => 'Super 30 scholarship',
            'slug' => 'scholarship',
            'website_url' => 'https://hcsagra.com/scholarship',
            'status' => $status,
            'name_field' => 'name',
            'mobile_field' => 'mobile',
            'parent_field' => 'parent_name',
            'extra_fields' => WebsiteForm::questionsFromText("Current class | Class 1, Class 5, Class 12\nArea or PIN code"),
            'whatsapp_enabled' => false,
        ]);
    }
}
