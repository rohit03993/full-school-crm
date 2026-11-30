<?php

namespace Tests\Feature;

use App\Enums\WebsiteFormStatus;
use App\Models\Enquiry;
use App\Models\WebsiteForm;
use App\Models\WebsiteFormKey;
use App\Services\WebsiteFormKeyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WebsiteFormLeadTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_active_form_saves_a_lead_and_skips_whatsapp_when_it_is_off(): void
    {
        $form = $this->form();
        $plain = app(WebsiteFormKeyService::class)->issue($form);

        $response = $this->postJson(route('api.website-forms.leads', $form->slug), [
            'apiKey' => $plain,
            'student_name' => 'Aarav Sharma',
            'parent_name' => 'Rohit Sharma',
            'phone' => '9876543210',
            'class' => 'Class 5',
            'area' => 'Agra',
        ]);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('whatsapp', 'skipped');

        $enquiry = Enquiry::query()->where('website_form_id', $form->id)->first();

        $this->assertNotNull($enquiry);
        $this->assertSame('Aarav Sharma', $enquiry->student->name);
        $this->assertSame('Rohit Sharma', $enquiry->student->father_name);
        $this->assertSame('9876543210', $enquiry->student->mobile);
        $this->assertStringContainsString('Class 5', (string) $enquiry->visits()->value('discussion_summary'));
        $this->assertDatabaseHas('website_form_submissions', [
            'website_form_id' => $form->id,
            'enquiry_id' => $enquiry->id,
            'whatsapp_status' => 'skipped',
        ]);
    }

    public function test_the_scholarship_page_can_register_without_an_api_key(): void
    {
        $form = WebsiteForm::query()->create([
            'name' => 'Scholarship',
            'slug' => 'scholarship',
            'status' => WebsiteFormStatus::Active,
            'name_field' => 'name',
            'mobile_field' => 'mobile',
            'parent_field' => 'parent_name',
            'whatsapp_enabled' => false,
        ]);

        $this->postJson(route('api.website-forms.register', $form->slug), [
            'student_name' => 'Aarav Sharma',
            'parent_name' => 'Rohit Sharma',
            'phone' => '9876543210',
            'class_applying' => 'Class 5',
            'area' => 'Rohta 282009',
        ])->assertCreated()
            ->assertJsonPath('success', true);

        $enquiry = Enquiry::query()->where('website_form_id', $form->id)->first();

        $this->assertNotNull($enquiry);
        $this->assertSame('Aarav Sharma', $enquiry->student->name);
        $this->assertSame('Rohit Sharma', $enquiry->student->father_name);
        $this->assertSame('9876543210', $enquiry->student->mobile);
        $this->assertStringContainsString('Class 5', (string) $enquiry->visits()->value('discussion_summary'));
        $this->assertStringContainsString('Rohta 282009', (string) $enquiry->visits()->value('discussion_summary'));
    }

    public function test_a_draft_form_and_a_bad_key_do_not_create_a_lead(): void
    {
        $form = $this->form(WebsiteFormStatus::Draft);
        $plain = app(WebsiteFormKeyService::class)->issue($form);

        $this->postJson(route('api.website-forms.leads', $form->slug), [
            'apiKey' => $plain,
            'student_name' => 'Aarav Sharma',
            'phone' => '9876543210',
        ])->assertForbidden();

        $form->update(['status' => WebsiteFormStatus::Active]);

        $this->postJson(route('api.website-forms.leads', $form->slug), [
            'apiKey' => 'form.wrong.key',
            'student_name' => 'Aarav Sharma',
            'phone' => '9876543210',
        ])->assertUnauthorized();

        $this->assertSame(0, Enquiry::query()->count());
        $this->assertSame(1, WebsiteFormKey::query()->count());
    }

    protected function form(WebsiteFormStatus $status = WebsiteFormStatus::Active): WebsiteForm
    {
        return WebsiteForm::query()->create([
            'name' => 'Scholarship',
            'slug' => 'scholarship',
            'status' => $status,
            'name_field' => 'student_name',
            'mobile_field' => 'phone',
            'parent_field' => 'parent_name',
            'whatsapp_enabled' => false,
        ]);
    }
}
