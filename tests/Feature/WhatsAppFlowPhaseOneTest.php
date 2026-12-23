<?php

namespace Tests\Feature;

use App\Enums\LeadSource;
use App\Enums\MetaWhatsAppMessageDirection;
use App\Enums\MetaWhatsAppMessageStatus;
use App\Enums\WhatsAppInchatAudience;
use App\Models\Enquiry;
use App\Models\MetaWhatsAppMessage;
use App\Models\Setting;
use App\Models\User;
use App\Models\WhatsAppChatButton;
use App\Models\WhatsAppChatQuestion;
use App\Models\WhatsAppInchatForm;
use App\Services\WhatsAppChatPathService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WhatsAppFlowPhaseOneTest extends TestCase
{
    use RefreshDatabase;

    private function configureMeta(): void
    {
        config([
            'meta_whatsapp.graph_version' => 'v20.0',
            'meta_whatsapp.phone_number_id' => '1234567890',
            'meta_whatsapp.access_token' => 'meta-test-token',
            'meta_whatsapp.waba_id' => 'waba-1',
        ]);

        Setting::setValue('meta_whatsapp.enabled', '1', 'meta_whatsapp');
        Setting::setValue('meta_whatsapp.app_secret', Crypt::encryptString('meta-app-secret'), 'meta_whatsapp');
    }

    public function test_contains_keyword_trigger_interactive_list_and_auto_assign_work_end_to_end(): void
    {
        $this->configureMeta();

        Http::fake([
            'https://graph.facebook.com/*' => Http::response([
                'messaging_product' => 'whatsapp',
                'messages' => [['id' => 'wamid.out.1']],
            ], 200),
        ]);

        $counselor = User::factory()->create(['is_active' => true, 'name' => 'Priya Counselor']);

        $form = WhatsAppInchatForm::query()->create([
            'name' => 'JEE NEET Admission Bot',
            'kind' => 'chat',
            'audience' => WhatsAppInchatAudience::EducationLead,
            'trigger_word' => 'admission',
            'trigger_keywords' => 'neet, jee, batch fees',
            'welcome_message' => 'Welcome to Coaching Admissions! Choose an option:',
            'thanks_message' => 'Thank you! Our counselor will call you shortly.',
            'fallback_message' => 'Please tap one of the buttons above.',
            'default_stream' => 'NEET',
            'assign_to_user_id' => $counselor->id,
            'enabled' => true,
            'status' => 'published',
        ]);

        $button = WhatsAppChatButton::query()->create([
            'whatsapp_inchat_form_id' => $form->id,
            'position' => 0,
            'title' => 'Courses & Fees',
            'action' => 'questions',
        ]);

        $q1 = WhatsAppChatQuestion::query()->create([
            'whatsapp_chat_button_id' => $button->id,
            'sort' => 0,
            'field_type' => 'short_text',
            'saves_as' => 'child_name',
            'label' => 'Student full name?',
            'is_required' => true,
        ]);

        $q2 = WhatsAppChatQuestion::query()->create([
            'whatsapp_chat_button_id' => $button->id,
            'sort' => 1,
            'field_type' => 'choices',
            'saves_as' => 'reply',
            'label' => 'Select your target class:',
            'is_required' => true,
            'choices' => ['Class 9 Found', 'Class 10 Found', 'Class 11 NEET', 'Class 12 NEET', 'Dropper NEET'],
        ]);

        $service = app(WhatsAppChatPathService::class);
        $storedPhone = app(\App\Services\StudentWhatsAppThreadService::class)->normalizePhoneForStorage('919876501111');

        // Open 24h session as webhook does when inbound message arrives
        MetaWhatsAppMessage::query()->create([
            'phone' => $storedPhone,
            'direction' => MetaWhatsAppMessageDirection::Inbound,
            'status' => MetaWhatsAppMessageStatus::Received,
            'body' => 'Hello sir, I want neet 2027 batch fees info',
            'message_timestamp' => now(),
        ]);

        // 1. Full sentence containing "neet" triggers the flow
        $handled = $service->handleInbound('919876501111', [
            'message_type' => 'text',
            'body_preview' => 'Hello sir, I want neet 2027 batch fees info',
        ], ['type' => 'text', 'text' => ['body' => 'Hello sir, I want neet 2027 batch fees info']], 'wamid.in.1');

        $this->assertTrue($handled);

        // 2. Tap "Courses & Fees"
        $service->handleInbound('919876501111', ['message_type' => 'interactive'], [
            'type' => 'interactive',
            'interactive' => ['type' => 'button_reply', 'button_reply' => ['id' => 'chatbtn:'.$button->id, 'title' => 'Courses & Fees']],
        ], 'wamid.in.2');

        // 3. Answer name -> triggers Interactive List (because q2 has 5 choices > 3)
        $service->handleInbound('919876501111', [
            'message_type' => 'text',
            'body_preview' => 'Aarav Sharma',
        ], ['type' => 'text', 'text' => ['body' => 'Aarav Sharma']], 'wamid.in.3');

        Http::assertSent(function ($request): bool {
            $data = $request->data();

            return data_get($data, 'interactive.type') === 'list'
                && count(data_get($data, 'interactive.action.sections.0.rows', [])) === 5;
        });

        // 4. Tap list_reply "Class 11 NEET" -> finishes flow, creates Lead with stream=NEET & assigned_to_user_id=$counselor->id
        $service->handleInbound('919876501111', ['message_type' => 'interactive'], [
            'type' => 'interactive',
            'interactive' => ['type' => 'list_reply', 'list_reply' => ['id' => 'chatopt:'.$q2->id.':2', 'title' => 'Class 11 NEET']],
        ], 'wamid.in.4');

        $enquiry = Enquiry::query()->latest('id')->first();
        $this->assertNotNull($enquiry);
        $this->assertSame(LeadSource::WhatsApp, $enquiry->lead_source);
        $this->assertSame('NEET', $enquiry->leadsquared_meta['stream'] ?? null);
        $this->assertSame($counselor->id, $enquiry->meeting_with_user_id);
    }
}
