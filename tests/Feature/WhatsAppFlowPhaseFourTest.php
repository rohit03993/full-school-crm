<?php

namespace Tests\Feature;

use App\Enums\MetaWhatsAppMessageDirection;
use App\Enums\MetaWhatsAppMessageStatus;
use App\Enums\RoleName;
use App\Enums\VisitStatus;
use App\Filament\Pages\ManageWhatsAppInchatForms;
use App\Models\Enquiry;
use App\Models\MetaWhatsAppMessage;
use App\Models\Setting;
use App\Models\Student;
use App\Models\User;
use App\Models\Visit;
use App\Models\WhatsAppChatSession;
use App\Models\WhatsAppInchatForm;
use App\Services\WhatsAppChatPathService;
use App\Services\WhatsAppInchatFormService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class WhatsAppFlowPhaseFourTest extends TestCase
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
        $seq = 0;
        Http::fake([
            'https://graph.facebook.com/*' => function () use (&$seq) {
                $seq++;

                return Http::response([
                    'messaging_product' => 'whatsapp',
                    'messages' => [['id' => 'wamid.test.out.'.$seq]],
                ], 200);
            },
        ]);
    }

    private function adminUser(): User
    {
        Role::findOrCreate(RoleName::SuperAdmin->value, 'web');
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole(RoleName::SuperAdmin->value);

        return $user;
    }

    public function test_value_based_conditional_branching_routes_and_saves_lead_end_to_end(): void
    {
        $this->configureMeta();

        $saved = app(WhatsAppInchatFormService::class)->saveChat([
            'name' => 'Scholarship Flow',
            'trigger_word' => 'merit2027',
            'enabled' => true,
            'welcome_message' => 'Welcome! Tap below to check scholarship.',
            'thanks_message' => 'Thank you for sharing your details.',
            'fallback_message' => 'Please tap Check Eligibility.',
            'buttons' => [[
                'title' => 'Check Eligibility',
                'action' => 'questions',
                'questions' => [
                    [
                        'label' => 'Student Name',
                        'field_type' => 'short_text',
                        'saves_as' => 'child_name',
                        'is_required' => true,
                    ],
                    [
                        'label' => 'Class 10 Percentage',
                        'field_type' => 'short_text',
                        'saves_as' => 'reply',
                        'is_required' => true,
                        'condition_rules' => [[
                            'operator' => 'gte',
                            'value' => '90',
                            'target_type' => 'reply_message',
                            'reply_message' => 'Congrats! You qualify for 75% Toppers Scholarship!',
                            'target_form_id' => null,
                        ]],
                    ],
                    [
                        'label' => 'Preferred Campus City',
                        'field_type' => 'short_text',
                        'saves_as' => 'city',
                        'is_required' => false,
                    ],
                ],
            ]],
        ], null, true);

        $this->assertSame('success', $saved['status']);
        $form = $saved['form']->fresh(['chatButtons.questions']);
        $button = $form->chatButtons->first();

        $service = app(WhatsAppChatPathService::class);

        foreach (['919876543210', '919876543211'] as $idx => $p) {
            MetaWhatsAppMessage::query()->create([
                'direction' => MetaWhatsAppMessageDirection::Inbound,
                'status' => MetaWhatsAppMessageStatus::Received,
                'phone' => $p,
                'message_type' => 'text',
                'body_preview' => 'merit2027',
                'wamid' => 'wamid.seed.'.$idx,
                'received_at' => now(),
            ]);
        }

        // Parent 1 scores 94% -> triggers >= 90 rule immediately, skips Q3, saves lead
        $this->assertTrue($service->handleInbound('919876543210', ['message_type' => 'text', 'body_preview' => 'merit2027'], ['type' => 'text', 'text' => ['body' => 'merit2027']], 'wamid.1'));
        $this->assertTrue($service->handleInbound('919876543210', ['message_type' => 'interactive'], [
            'type' => 'interactive',
            'interactive' => ['type' => 'button_reply', 'button_reply' => ['id' => 'chatbtn:'.$button->id, 'title' => 'Check Eligibility']],
        ], 'wamid.2'));
        $this->assertTrue($service->handleInbound('919876543210', ['message_type' => 'text', 'body_preview' => 'Aarav Sharma'], ['type' => 'text', 'text' => ['body' => 'Aarav Sharma']], 'wamid.3'));
        $this->assertTrue($service->handleInbound('919876543210', ['message_type' => 'text', 'body_preview' => '94%'], ['type' => 'text', 'text' => ['body' => '94%']], 'wamid.4'));

        Http::assertSent(fn ($req) => str_contains((string) $req->body(), '75% Toppers Scholarship'));
        $student = Student::query()->where('name', 'Aarav Sharma')->first();
        $this->assertNotNull($student);
        $this->assertSame(1, Enquiry::query()->where('student_id', $student->id)->count());
        $this->assertDatabaseHas('whatsapp_chat_sessions', [
            'phone' => '919876543210',
            'whatsapp_inchat_form_id' => $form->id,
            'status' => 'done',
        ]);

        // Parent 2 scores 68% -> does not match >= 90 -> proceeds to Q3 normally
        $service->handleInbound('919876543211', ['message_type' => 'text', 'body_preview' => 'merit2027'], ['type' => 'text', 'text' => ['body' => 'merit2027']], 'wamid.5');
        $service->handleInbound('919876543211', ['message_type' => 'interactive'], [
            'type' => 'interactive',
            'interactive' => ['type' => 'button_reply', 'button_reply' => ['id' => 'chatbtn:'.$button->id, 'title' => 'Check Eligibility']],
        ], 'wamid.6');
        $service->handleInbound('919876543211', ['message_type' => 'text', 'body_preview' => 'Riya Verma'], ['type' => 'text', 'text' => ['body' => 'Riya Verma']], 'wamid.7');
        $service->handleInbound('919876543211', ['message_type' => 'text', 'body_preview' => '68%'], ['type' => 'text', 'text' => ['body' => '68%']], 'wamid.8');

        Http::assertSent(fn ($req) => str_contains((string) $req->body(), 'Preferred Campus City'));
    }

    public function test_simulator_autosave_and_node_stats_work_without_side_effects(): void
    {
        $this->configureMeta();
        $user = $this->adminUser();
        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $saved = app(WhatsAppInchatFormService::class)->saveChat([
            'name' => 'Coaching Pro Flow',
            'trigger_word' => 'pro2027',
            'welcome_message' => 'Hello parent!',
            'thanks_message' => 'Done!',
            'fallback_message' => 'Tap an option.',
            'buttons' => [[
                'title' => 'Merit Check',
                'action' => 'questions',
                'questions' => [[
                    'label' => 'Enter Score',
                    'field_type' => 'short_text',
                    'saves_as' => 'reply',
                    'is_required' => true,
                    'condition_rules' => [[
                        'operator' => 'gte',
                        'value' => '85',
                        'target_type' => 'reply_message',
                        'reply_message' => 'Merit batch unlocked!',
                        'target_form_id' => null,
                    ]],
                ]],
            ]],
        ], null, true);

        /** @var WhatsAppInchatForm $form */
        $form = $saved['form']->fresh(['chatButtons']);
        $btn = $form->chatButtons->first();

        WhatsAppChatSession::query()->create([
            'phone' => '919111111111',
            'whatsapp_inchat_form_id' => $form->id,
            'whatsapp_chat_button_id' => $btn->id,
            'question_index' => 1,
            'answers' => [],
            'status' => 'done',
        ]);

        $component = Livewire::test(ManageWhatsAppInchatForms::class)
            ->call('editFlow', $form->id);

        $stats = $component->instance()->buttonStats();
        $this->assertSame(['taps' => 1, 'done' => 1], $stats[$btn->id]);

        // Test background autoSaveDraft preserves published status
        $component->set('flowName', 'Coaching Pro Flow Updated')
            ->call('autoSaveDraft')
            ->assertSet('lastAutoSavedAt', fn ($v) => is_string($v) && $v !== '');

        $this->assertDatabaseHas('whatsapp_inchat_forms', [
            'id' => $form->id,
            'name' => 'Coaching Pro Flow Updated',
            'status' => 'published',
        ]);

        // Test in-browser simulator dry-run (creates 0 leads)
        $component->call('openSimulator')
            ->assertSet('showSimulatorModal', true)
            ->assertSee('In-Browser Flow Simulator (dry-run)')
            ->call('simTapOption', '0')
            ->set('simInput', '91')
            ->call('simSendText')
            ->assertSet('simDone', true);

        $messages = $component->get('simMessages');
        $this->assertSame('Merit batch unlocked!', end($messages)['text']);
        $this->assertSame(0, Enquiry::query()->count());
    }

    public function test_guide_modal_trigger_conflict_detection_and_smart_button_flow_connect(): void
    {
        $this->configureMeta();
        $user = $this->adminUser();
        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $existing = app(WhatsAppInchatFormService::class)->saveChat([
            'name' => 'JEE Foundation 2027',
            'trigger_word' => 'jeefound2027',
            'trigger_keywords' => 'iit jee, jee foundation',
            'enabled' => true,
            'welcome_message' => 'Welcome to JEE Foundation!',
            'thanks_message' => 'Thanks!',
            'fallback_message' => 'Tap an option.',
            'buttons' => [['title' => 'Class 11 JEE', 'action' => 'handoff', 'handoff_message' => 'We will call you.']],
        ], null, true)['form'];

        $component = Livewire::test(ManageWhatsAppInchatForms::class)
            ->call('startNewFlow')
            ->call('openGuide')
            ->assertSet('showGuideModal', true)
            ->assertSee('How WhatsApp Flow Builder Works')
            ->call('closeGuide')
            ->assertSet('showGuideModal', false)
            ->set('flowWord', 'jeefound2027')
            ->set('flowKeywords', 'iit jee');

        $conflicts = $component->instance()->findTriggerConflicts();
        $this->assertCount(1, $conflicts);
        $this->assertSame($existing->id, $conflicts[0]['id']);

        $matches = $component->instance()->matchingFlowsForButton('IIT JEE');
        $this->assertNotEmpty($matches);
        $this->assertSame($existing->id, $matches[0]['id']);

        $component->call('connectButtonToFlow', '0', $existing->id)
            ->assertSet('chatButtons.0.action', 'jump_flow')
            ->assertSet('chatButtons.0.target_form_id', $existing->id);
    }

    public function test_admin_can_clear_flow_replies_and_then_delete_flow(): void
    {
        $this->configureMeta();
        $user = $this->adminUser();
        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $form = app(WhatsAppInchatFormService::class)->saveChat([
            'name' => 'Temp Test Flow',
            'trigger_word' => 'temptest2027',
            'enabled' => true,
            'welcome_message' => 'Hello!',
            'thanks_message' => 'Thanks!',
            'fallback_message' => 'Tap an option.',
            'buttons' => [['title' => 'Info', 'action' => 'handoff', 'handoff_message' => 'Call soon.']],
        ], null, true)['form'];

        $student = Student::query()->create([
            'name' => 'Test Lead',
            'mobile' => '9876543219',
        ]);

        Visit::query()->create([
            'student_id' => $student->id,
            'visit_date' => now()->toDateString(),
            'status' => VisitStatus::cases()[0],
            'remarks' => 'whatsapp_lead:temptest2027',
            'discussion_summary' => "Temp Test Flow\nButton: Info",
        ]);

        WhatsAppChatSession::query()->create([
            'phone' => '919876543219',
            'whatsapp_inchat_form_id' => $form->id,
            'question_index' => 0,
            'answers' => [],
            'status' => 'done',
        ]);

        $component = Livewire::test(ManageWhatsAppInchatForms::class)
            ->assertSee('AI Flow Prompt')
            ->assertSee('Download .txt')
            ->call('openFlow', 'form_'.$form->id)
            ->assertSee('Delete replies (1)')
            ->call('deleteFlow', $form->id);

        // Blocked while replies exist
        $this->assertDatabaseHas('whatsapp_inchat_forms', ['id' => $form->id]);

        // Clear replies then delete flow
        $component->call('clearFlowReplies', $form->id)
            ->assertSee('Delete')
            ->call('deleteFlow', $form->id);

        $this->assertDatabaseMissing('whatsapp_inchat_forms', ['id' => $form->id]);
        $this->assertDatabaseCount('whatsapp_chat_sessions', 0);
    }

    public function test_copy_questions_to_siblings_clones_only_ask_questions_siblings(): void
    {
        $this->configureMeta();
        $user = $this->adminUser();
        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $component = Livewire::test(ManageWhatsAppInchatForms::class)
            ->call('startNewFlow')
            ->set('chatButtons', [
                [
                    'key' => 'm1',
                    'title' => 'Class 11th',
                    'action' => 'menu',
                    'buttons' => [
                        [
                            'key' => 's1',
                            'title' => '11th Bio',
                            'action' => 'questions',
                            'questions' => [
                                ['key' => 'q1', 'label' => 'Student Name', 'field_type' => 'short_text', 'saves_as' => 'child_name', 'is_required' => true, 'choices' => '', 'condition_rules' => []],
                                ['key' => 'q2', 'label' => 'City', 'field_type' => 'short_text', 'saves_as' => 'city', 'is_required' => true, 'choices' => '', 'condition_rules' => []],
                            ],
                        ],
                        [
                            'key' => 's2',
                            'title' => '11th Commerce',
                            'action' => 'questions',
                            'questions' => [],
                        ],
                        [
                            'key' => 's3',
                            'title' => 'Talk to Office',
                            'action' => 'handoff',
                            'questions' => [],
                        ],
                    ],
                ],
            ])
            ->call('copyQuestionsToSiblings', '0.buttons.0');

        $this->assertCount(2, $component->get('chatButtons.0.buttons.1.questions'));
        $this->assertSame('City', $component->get('chatButtons.0.buttons.1.questions.1.label'));
        $this->assertCount(0, $component->get('chatButtons.0.buttons.2.questions'));

        // Verify simulator rejects invalid 10-digit mobile and accepts valid 10-digit mobile
        $component->set('chatButtons.0.buttons.0.questions.0.field_type', 'mobile')
            ->call('openSimulator')
            ->call('simTapOption', '0')
            ->call('simTapOption', '0.buttons.0')
            ->set('simInput', '12345')
            ->call('simSendText')
            ->assertSet('simQuestionIndex', 0);

        $component->set('simInput', '9876543210')
            ->call('simSendText')
            ->assertSet('simQuestionIndex', 1);

        // Verify + Add Option pre-fills "Option N" and simulator renders clickable choice pills
        $component->call('addChatButton');
        $this->assertSame('Option 2', $component->get('chatButtons.1.title'));

        $component->set('chatButtons.0.buttons.1.questions.0.field_type', 'choices')
            ->set('chatButtons.0.buttons.1.questions.0.choices', 'Yes, No')
            ->call('openSimulator')
            ->call('simTapOption', '0')
            ->call('simTapOption', '0.buttons.1')
            ->assertSet('simChoices', ['Yes', 'No'])
            ->call('simTapChoice', 'Yes')
            ->assertSet('simQuestionIndex', 1);
    }
}
