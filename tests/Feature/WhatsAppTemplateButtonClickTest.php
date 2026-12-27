<?php

namespace Tests\Feature;

use App\Enums\CrmPermission;
use App\Enums\MetaWhatsAppMessageDirection;
use App\Enums\WhatsAppAudienceType;
use App\Enums\WhatsAppCampaignStatus;
use App\Livewire\WhatsAppButtonClicksPanel;
use App\Models\MetaWhatsAppMessage;
use App\Models\MetaWhatsAppTemplate;
use App\Models\Student;
use App\Models\User;
use App\Models\WhatsAppCampaign;
use App\Models\WhatsAppCampaignRecipient;
use App\Models\WhatsAppTemplate;
use App\Models\WhatsAppTemplateButtonClick;
use App\Services\MetaWhatsAppWebhookService;
use App\Services\WhatsAppTemplateButtonClickService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class WhatsAppTemplateButtonClickTest extends TestCase
{
    use RefreshDatabase;

    public function test_webhook_records_quick_reply_button_click_idempotently_for_template_and_campaign(): void
    {
        $student = Student::query()->create([
            'name' => 'Aarav Sharma',
            'mobile' => '9876543210',
            'is_enrolled' => false,
        ]);

        $metaTemplate = MetaWhatsAppTemplate::query()->create([
            'name' => 'sci_exhibition2026',
            'language' => 'en',
            'status' => 'APPROVED',
            'param_count' => 1,
            'body' => 'Hello {{1}}, join our science exhibition!',
            'components' => [
                ['type' => 'BODY', 'text' => 'Hello {{1}}, join our science exhibition!'],
                [
                    'type' => 'BUTTONS',
                    'buttons' => [
                        ['type' => 'QUICK_REPLY', 'text' => 'Yes, I am interested'],
                        ['type' => 'QUICK_REPLY', 'text' => 'Not participating'],
                    ],
                ],
            ],
            'is_active' => true,
        ]);

        $localTemplate = WhatsAppTemplate::query()->create([
            'name' => 'sci_exhibition2026',
            'body' => 'Hello {{1}}, join our science exhibition!',
            'param_count' => 1,
            'is_active' => true,
        ]);

        $campaign = WhatsAppCampaign::query()->create([
            'name' => 'Science Exhibition Blast',
            'whatsapp_template_id' => $localTemplate->id,
            'audience_type' => WhatsAppAudienceType::Leads,
            'status' => WhatsAppCampaignStatus::Completed,
            'total_recipients' => 10,
            'sent_count' => 10,
        ]);

        $recipient = WhatsAppCampaignRecipient::query()->create([
            'whatsapp_campaign_id' => $campaign->id,
            'student_id' => $student->id,
            'phone' => '919876543210',
            'status' => 'sent',
        ]);

        MetaWhatsAppMessage::query()->create([
            'wamid' => 'wamid.outbound.100',
            'direction' => MetaWhatsAppMessageDirection::Outbound->value,
            'phone' => '919876543210',
            'student_id' => $student->id,
            'template_name' => 'sci_exhibition2026',
            'language' => 'en',
            'body_preview' => 'Hello Aarav Sharma, join our science exhibition!',
            'message_type' => 'template',
            'whatsapp_campaign_recipient_id' => $recipient->id,
            'status' => 'sent',
            'status_at' => now()->subMinutes(10),
        ]);

        $payload = [
            'entry' => [[
                'changes' => [[
                    'value' => [
                        'contacts' => [[
                            'wa_id' => '919876543210',
                            'profile' => ['name' => 'Aarav Parent'],
                        ]],
                        'messages' => [[
                            'from' => '919876543210',
                            'id' => 'wamid.inbound.click.1',
                            'timestamp' => (string) now()->timestamp,
                            'type' => 'button',
                            'context' => ['id' => 'wamid.outbound.100'],
                            'button' => [
                                'text' => 'Yes, I am interested',
                                'payload' => 'Yes, I am interested',
                            ],
                        ]],
                    ],
                ]],
            ]],
        ];

        $webhook = app(MetaWhatsAppWebhookService::class);
        $webhook->process($payload);
        // Duplicate webhook retry must not create a second click row.
        $webhook->process($payload);

        $this->assertSame(1, WhatsAppTemplateButtonClick::query()->count());

        $click = WhatsAppTemplateButtonClick::query()->firstOrFail();
        $this->assertSame($metaTemplate->id, $click->meta_whatsapp_template_id);
        $this->assertSame('sci_exhibition2026', $click->template_name);
        $this->assertSame($campaign->id, $click->whatsapp_campaign_id);
        $this->assertSame($student->id, $click->student_id);
        $this->assertSame('919876543210', $click->phone);
        $this->assertSame('Yes, I am interested', $click->button_text);

        $summary = app(WhatsAppTemplateButtonClickService::class)->summary(
            metaTemplateId: $metaTemplate->id,
        );

        $this->assertSame(1, $summary['total_sent']);
        $this->assertSame(1, $summary['total_clicks']);
        $this->assertSame(0, $summary['no_reply']);
        $this->assertCount(2, $summary['buttons']);
        $this->assertSame('Yes, I am interested', $summary['buttons'][0]['label']);
        $this->assertSame(1, $summary['buttons'][0]['count']);
        $this->assertSame('Not participating', $summary['buttons'][1]['label']);
        $this->assertSame(0, $summary['buttons'][1]['count']);
    }

    public function test_button_clicks_panel_filters_and_respects_mobile_visibility(): void
    {
        Permission::findOrCreate(CrmPermission::StudentsViewMobile->value, 'web');

        $admin = User::factory()->create();
        $admin->givePermissionTo(CrmPermission::StudentsViewMobile->value);
        $maskedStaff = User::factory()->create();

        $student = Student::query()->create([
            'name' => 'Diya Verma',
            'mobile' => '9811122233',
        ]);

        $template = MetaWhatsAppTemplate::query()->create([
            'name' => 'sci_exhibition2026',
            'language' => 'en',
            'status' => 'APPROVED',
            'param_count' => 0,
            'body' => 'Join us!',
            'is_active' => true,
        ]);

        WhatsAppTemplateButtonClick::query()->create([
            'meta_whatsapp_template_id' => $template->id,
            'template_name' => 'sci_exhibition2026',
            'student_id' => $student->id,
            'phone' => '919811122233',
            'button_text' => 'Yes, I am interested',
            'inbound_wamid' => 'wamid.panel.1',
            'clicked_at' => now(),
        ]);

        WhatsAppTemplateButtonClick::query()->create([
            'meta_whatsapp_template_id' => $template->id,
            'template_name' => 'sci_exhibition2026',
            'phone' => '919800011122',
            'button_text' => 'Not participating',
            'inbound_wamid' => 'wamid.panel.2',
            'clicked_at' => now(),
        ]);

        $this->actingAs($admin);

        Livewire::test(WhatsAppButtonClicksPanel::class, ['metaTemplateId' => $template->id])
            ->assertSee('Diya Verma')
            ->assertSee('919811122233')
            ->assertSee('919800011122')
            ->call('setButtonFilter', 'Yes, I am interested')
            ->assertSee('Diya Verma')
            ->assertDontSee('919800011122');

        $this->actingAs($maskedStaff);

        Livewire::test(WhatsAppButtonClicksPanel::class, ['metaTemplateId' => $template->id])
            ->assertSee('Diya Verma')
            ->assertSee('Hidden')
            ->assertDontSee('919811122233');
    }

    public function test_backfill_indexes_existing_inbound_button_messages(): void
    {
        MetaWhatsAppMessage::query()->create([
            'wamid' => 'wamid.out.backfill',
            'direction' => MetaWhatsAppMessageDirection::Outbound->value,
            'phone' => '919999888877',
            'template_name' => 'sci_exhibition2026',
            'body_preview' => 'Join us!',
            'message_type' => 'template',
            'status' => 'sent',
            'status_at' => now()->subHour(),
        ]);

        MetaWhatsAppMessage::query()->create([
            'wamid' => 'wamid.in.backfill',
            'direction' => MetaWhatsAppMessageDirection::Inbound->value,
            'phone' => '919999888877',
            'body_preview' => 'Yes, I am interested',
            'message_type' => 'button',
            'payload' => [
                'id' => 'wamid.in.backfill',
                'type' => 'button',
                'context' => ['id' => 'wamid.out.backfill'],
                'button' => ['text' => 'Yes, I am interested'],
            ],
            'status' => 'received',
            'status_at' => now()->subMinutes(30),
        ]);

        $count = app(WhatsAppTemplateButtonClickService::class)->backfillFromInboundMessages();

        $this->assertSame(1, $count);
        $this->assertDatabaseHas('whatsapp_template_button_clicks', [
            'template_name' => 'sci_exhibition2026',
            'phone' => '919999888877',
            'button_text' => 'Yes, I am interested',
        ]);
    }

    public function test_manual_and_crm_mapped_template_parameters_work_together(): void
    {
        $options = \App\Services\WhatsAppTemplateParamResolver::sourceOptions();
        $this->assertArrayHasKey('manual', $options);
        $this->assertArrayHasKey('student.name', $options);

        $template = \App\Models\WhatsAppTemplate::query()->create([
            'name' => 'motion_utility_notice',
            'param_count' => 10,
            'param_mappings' => [
                'student.name',
                'manual', 'manual', 'manual', 'manual', 'manual',
                'manual', 'manual', 'manual', 'manual',
            ],
            'body' => 'Hello {{1}}, details for {{2}} in {{3}}',
            'is_active' => true,
        ]);

        $fields = \App\Support\WhatsAppCampaignFormHelper::messageDetailFields($template->id);
        // 1 summary placeholder (for {{1}} student.name) + 1 Grid (9 manual fields) + 1 live_message_preview
        $this->assertCount(3, $fields);

        $previewHtml = \App\Support\WhatsAppCampaignFormHelper::renderLiveMessagePreview(
            $template,
            [1 => 'Motion Open Test', 2 => 'Agra'],
        )->toHtml();
        $this->assertStringContainsString('[Student / Lead name]', $previewHtml);
        $this->assertStringContainsString('Motion Open Test', $previewHtml);
        $this->assertStringContainsString('Agra', $previewHtml);

        $student = Student::query()->create(['name' => 'Aarav Sharma', 'mobile' => '9876543210']);
        $campaign = new WhatsAppCampaign([
            'campaign_variables' => [
                '_manual' => [
                    1 => 'Motion Open Test',
                    2 => 'Agra',
                    3 => '30 Dec 2026',
                    4 => '02 Jan 2027, 10 AM',
                    5 => '05 Jan 2027',
                    6 => 'Offline',
                    7 => 'Civil Lines, Agra',
                    8 => 'https://motion.taskbook.co.in',
                    9 => '9876500000',
                ],
            ],
        ]);

        $resolved = app(\App\Services\WhatsAppTemplateParamResolver::class)->resolveAll(
            $template->paramSources(),
            $student,
            null,
            null,
            $campaign,
        );

        $this->assertSame([
            'Aarav Sharma',
            'Motion Open Test',
            'Agra',
            '30 Dec 2026',
            '02 Jan 2027, 10 AM',
            '05 Jan 2027',
            'Offline',
            'Civil Lines, Agra',
            'https://motion.taskbook.co.in',
            '9876500000',
        ], $resolved);
    }
}
