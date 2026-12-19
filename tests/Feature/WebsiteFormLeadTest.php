<?php

namespace Tests\Feature;

use App\Enums\WebsiteFormStatus;
use App\Models\Enquiry;
use App\Models\Setting;
use App\Models\WebsiteForm;
use App\Models\WebsiteFormKey;
use App\Services\MetaWhatsAppService;
use App\Services\WebsiteFormKeyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Mockery;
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

    public function test_a_website_form_can_send_and_check_a_whatsapp_code_without_saving_a_lead(): void
    {
        Setting::setValue('meta_whatsapp.enabled', '1', 'meta_whatsapp');
        Setting::setValue('meta_whatsapp.otp_template_name', 'login_otp', 'meta_whatsapp');
        Setting::setValue('meta_whatsapp.otp_template_language', 'en', 'meta_whatsapp');
        Setting::flushValueCache();

        $form = $this->form();

        $meta = Mockery::mock(MetaWhatsAppService::class);
        $meta->shouldReceive('isConfigured')->andReturn(true);
        $meta->shouldReceive('sendAuthenticationOtp')
            ->once()
            ->andReturnUsing(function (string $phone, string $otp) {
                Cache::put('test_form_otp', $otp, 60);

                return ['status' => 'success', 'message_id' => 'wamid.form'];
            });
        $this->app->instance(MetaWhatsAppService::class, $meta);

        $this->postJson(route('api.website-forms.otp', $form->slug), [
            'phone' => '9876543210',
        ])->assertOk()
            ->assertJsonPath('success', true);

        $this->postJson(route('api.website-forms.otp.check', $form->slug), [
            'phone' => '9876543210',
            'otp' => '0000',
        ])->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->assertSame(0, Enquiry::query()->count());

        $this->postJson(route('api.website-forms.otp.check', $form->slug), [
            'phone' => '9876543210',
            'otp' => (string) Cache::get('test_form_otp'),
        ])->assertOk()
            ->assertJsonPath('success', true);
    }

    public function test_register_requires_verified_otp_when_whatsapp_otp_is_active(): void
    {
        Setting::setValue('meta_whatsapp.enabled', '1', 'meta_whatsapp');
        Setting::setValue('meta_whatsapp.otp_template_name', 'login_otp', 'meta_whatsapp');
        Setting::flushValueCache();

        $meta = Mockery::mock(MetaWhatsAppService::class);
        $meta->shouldReceive('isConfigured')->andReturn(true);
        $meta->shouldReceive('defaultLanguage')->andReturn('en');
        $meta->shouldReceive('sendAuthenticationOtp')
            ->once()
            ->andReturnUsing(function (string $phone, string $otp) {
                Cache::put('register_test_otp', $otp, 60);

                return ['status' => 'success', 'message_id' => 'wamid.reg'];
            });
        $this->app->instance(MetaWhatsAppService::class, $meta);

        $form = WebsiteForm::query()->create([
            'name' => 'Contact page',
            'slug' => 'contact-page',
            'status' => WebsiteFormStatus::Active,
            'is_contact_page' => true,
            'name_field' => 'student_name',
            'mobile_field' => 'mobile',
            'whatsapp_enabled' => false,
        ]);

        // Unverified submission is rejected with 422 when WhatsApp OTP is enabled
        $this->postJson(route('api.website-forms.register', $form->slug), [
            'student_name' => 'Bot Lead',
            'phone' => '9876500123',
        ])->assertUnprocessable();

        $this->assertSame(0, Enquiry::query()->count());

        // After verifying OTP for this form, registration succeeds
        $this->postJson(route('api.website-forms.otp', $form->slug), [
            'phone' => '9876500123',
        ])->assertOk();

        $this->postJson(route('api.website-forms.otp.check', $form->slug), [
            'phone' => '9876500123',
            'otp' => (string) Cache::get('register_test_otp'),
        ])->assertOk();

        $this->postJson(route('api.website-forms.register', $form->slug), [
            'student_name' => 'Verified Lead',
            'phone' => '9876500123',
        ])->assertCreated()
            ->assertJsonPath('success', true);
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
