<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\WhatsAppChatButton;
use App\Services\WhatsAppInchatFormService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WhatsAppChatPathTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_parent_taps_a_button_answers_and_becomes_a_lead(): void
    {
        $this->configureWhatsApp();
        $form = $this->chat();
        $admission = WhatsAppChatButton::query()->where('title', 'Admission')->first();
        $office = WhatsAppChatButton::query()->where('title', 'Talk to office')->first();

        Http::fake([
            'https://graph.facebook.com/v20.0/1234567890/messages' => Http::response([
                'messages' => [['id' => 'wamid.CHATOUT']],
            ], 200),
        ]);

        $this->postWebhook($this->textPayload('wamid.WORD', '919876503030', 'admission'));

        Http::assertSent(function ($request): bool {
            $titles = collect(data_get($request->data(), 'interactive.action.buttons'))
                ->pluck('reply.title')
                ->all();

            return data_get($request->data(), 'interactive.type') === 'button'
                && $titles === ['Admission', 'Talk to office'];
        });

        $this->postWebhook($this->buttonPayload('wamid.TAP', '919876503030', 'chatbtn:'.$admission->id, 'Admission'));
        $this->postWebhook($this->textPayload('wamid.NAME', '919876503030', 'Riya Sharma'));

        $this->assertDatabaseHas('students', [
            'name' => 'Riya Sharma',
            'mobile' => '9876503030',
        ]);
        $this->assertDatabaseHas('enquiries', [
            'lead_source' => 'whatsapp',
        ]);
        $this->assertDatabaseHas('visits', [
            'remarks' => 'whatsapp_lead:wamid.NAME',
        ]);
        $this->assertNotNull($form->id);
        $this->assertNotNull($office->id);
    }

    public function test_talk_to_office_does_not_create_a_lead(): void
    {
        $this->configureWhatsApp();
        $this->chat();
        $office = WhatsAppChatButton::query()->where('title', 'Talk to office')->first();

        Http::fake([
            'https://graph.facebook.com/v20.0/1234567890/messages' => Http::response([
                'messages' => [['id' => 'wamid.CHATOUT']],
            ], 200),
        ]);

        $this->postWebhook($this->textPayload('wamid.WORD2', '919876504040', 'admission'));
        $this->postWebhook($this->buttonPayload('wamid.OFFICE', '919876504040', 'chatbtn:'.$office->id, 'Talk to office'));
        $sent = count(Http::recorded());
        $this->postWebhook($this->textPayload('wamid.LATER', '919876504040', 'I am outside'));

        $this->assertDatabaseCount('enquiries', 0);
        $this->assertSame($sent, count(Http::recorded()));
    }

    public function test_a_short_mobile_is_asked_again(): void
    {
        $this->configureWhatsApp();
        app(WhatsAppInchatFormService::class)->saveChat([
            'name' => 'Admission enquiry',
            'trigger_word' => 'admission',
            'welcome_message' => 'Hello. How can we help?',
            'thanks_message' => 'Thank you. We have your details.',
            'fallback_message' => 'Please tap one of the buttons.',
            'buttons' => [[
                'title' => 'Admission',
                'action' => 'questions',
                'questions' => [[
                    'label' => 'Mobile',
                    'field_type' => 'mobile',
                    'is_required' => true,
                ]],
            ]],
        ], null, true);
        $button = WhatsAppChatButton::query()->where('title', 'Admission')->first();

        Http::fake([
            'https://graph.facebook.com/v20.0/1234567890/messages' => Http::response([
                'messages' => [['id' => 'wamid.CHATOUT']],
            ], 200),
        ]);

        $this->postWebhook($this->textPayload('wamid.WORD3', '919876505050', 'admission'));
        $this->postWebhook($this->buttonPayload('wamid.TAP3', '919876505050', 'chatbtn:'.$button->id, 'Admission'));
        $this->postWebhook($this->textPayload('wamid.BAD', '919876505050', '12345'));

        $this->assertDatabaseCount('enquiries', 0);

        $this->postWebhook($this->textPayload('wamid.GOOD', '919876505050', '9876505050'));

        $this->assertDatabaseHas('students', [
            'mobile' => '9876505050',
        ]);
    }

    /**
     * @return \App\Models\WhatsAppInchatForm
     */
    protected function chat()
    {
        $result = app(WhatsAppInchatFormService::class)->saveChat([
            'name' => 'Admission enquiry',
            'trigger_word' => 'admission',
            'welcome_message' => 'Hello. How can we help?',
            'thanks_message' => 'Thank you. We have your details.',
            'fallback_message' => 'Please tap one of the buttons.',
            'buttons' => [
                [
                    'title' => 'Admission',
                    'action' => 'questions',
                    'questions' => [[
                        'label' => 'Your name',
                        'field_type' => 'short_text',
                        'is_required' => true,
                    ]],
                ],
                [
                    'title' => 'Talk to office',
                    'action' => 'handoff',
                    'handoff_message' => 'Please wait. The office will reply in this chat.',
                ],
            ],
        ], null, true);

        return $result['form'];
    }

    protected function configureWhatsApp(): void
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

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function postWebhook(array $payload): void
    {
        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        $signature = 'sha256='.hash_hmac('sha256', $body, 'meta-app-secret');

        $this->call(
            'POST',
            '/webhooks/meta/whatsapp',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_HUB_SIGNATURE_256' => $signature,
            ],
            $body,
        )->assertOk();
    }

    /**
     * @return array<string, mixed>
     */
    protected function textPayload(string $wamid, string $from, string $text): array
    {
        return [
            'object' => 'whatsapp_business_account',
            'entry' => [[
                'changes' => [[
                    'value' => [
                        'messages' => [[
                            'from' => $from,
                            'id' => $wamid,
                            'type' => 'text',
                            'text' => ['body' => $text],
                        ]],
                    ],
                ]],
            ]],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function buttonPayload(string $wamid, string $from, string $id, string $title): array
    {
        return [
            'object' => 'whatsapp_business_account',
            'entry' => [[
                'changes' => [[
                    'value' => [
                        'messages' => [[
                            'from' => $from,
                            'id' => $wamid,
                            'type' => 'interactive',
                            'interactive' => [
                                'type' => 'button_reply',
                                'button_reply' => [
                                    'id' => $id,
                                    'title' => $title,
                                ],
                            ],
                        ]],
                    ],
                ]],
            ]],
        ];
    }
}
