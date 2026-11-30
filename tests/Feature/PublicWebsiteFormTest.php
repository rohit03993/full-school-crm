<?php

namespace Tests\Feature;

use App\Enums\WebsiteFormStatus;
use App\Models\Enquiry;
use App\Models\WebsiteForm;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
            ->assertSee('Area or PIN code');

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
