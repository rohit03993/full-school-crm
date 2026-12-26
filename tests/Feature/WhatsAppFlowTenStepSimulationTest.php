<?php

namespace Tests\Feature;

use App\Enums\MetaWhatsAppMessageDirection;
use App\Enums\MetaWhatsAppMessageStatus;
use App\Enums\RoleName;
use App\Filament\Pages\ManageWhatsAppInchatForms;
use App\Models\Enquiry;
use App\Models\MetaWhatsAppMessage;
use App\Models\Setting;
use App\Models\Student;
use App\Models\User;
use App\Models\WhatsAppInchatForm;
use App\Services\StudentWhatsAppThreadService;
use App\Services\WhatsAppChatPathService;
use App\Services\WhatsAppFlowReplyList;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class WhatsAppFlowTenStepSimulationTest extends TestCase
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

    public function test_fresh_ten_step_flow_build_edit_publish_and_end_to_end_whatsapp_simulation(): void
    {
        $this->configureMeta();

        $seq = 0;
        Http::fake([
            'https://graph.facebook.com/*' => function () use (&$seq) {
                $seq++;

                return Http::response([
                    'messaging_product' => 'whatsapp',
                    'messages' => [['id' => 'wamid.sim.'.$seq]],
                ], 200);
            },
        ]);

        Role::findOrCreate(RoleName::SuperAdmin->value, 'web');
        $admin = User::factory()->create(['is_active' => true, 'name' => 'Counselor Sim']);
        $admin->assignRole(RoleName::SuperAdmin->value);

        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        // Build a fresh multi-branch flow from scratch using only Visual Flow Builder actions
        $component = Livewire::test(ManageWhatsAppInchatForms::class)
            ->call('startNewFlow')
            ->call('loadCoachingSample')
            ->set('flowWord', 'sim2027')
            ->set('flowName', '10-Step Coaching Flow')
            ->set('flowKeywords', 'simulation, demo2027')
            ->set('flowStream', 'NEET')
            ->set('flowAssignUserId', $admin->id)
            ->set('chatWelcome', 'Welcome! Choose your track:')
            ->set('chatThanks', 'Thank you! Counselor will call you.')
            ->set('chatFallback', 'Please pick one option.')
            // Option 0: Sub-menu (JEE -> Class 11, Class 12; delete 3rd sub-button)
            ->set('chatButtons.0.title', 'JEE')
            ->set('chatButtons.0.action', 'menu')
            ->set('chatButtons.0.menu_message', 'Select JEE batch:')
            ->call('selectCanvasNode', 'btn_0_2', 0, true)
            ->call('removeNextButton', '0', 2)
            ->assertSet('canvasDrawerOpen', false)
            // Option 1: NEET with 4 questions + reorder
            ->set('chatButtons.1.title', 'NEET')
            ->set('chatButtons.1.action', 'questions')
            ->set('chatButtons.1.questions', [])
            ->call('addLeadQuestion', '1', 'child_name')
            ->call('addLeadQuestion', '1', 'father_name')
            ->call('addLeadQuestion', '1', 'mobile')
            ->call('addChatQuestion', '1')
            ->set('chatButtons.1.questions.3.label', 'Target NEET score?')
            ->call('moveChatQuestion', '1', 3, -1)
            // Option 2: Scholarship with 5-choice Interactive List
            ->set('chatButtons.2.title', 'Scholarship')
            ->set('chatButtons.2.action', 'questions')
            ->set('chatButtons.2.questions.0.label', 'Which class?')
            ->set('chatButtons.2.questions.0.field_type', 'choices')
            ->set('chatButtons.2.questions.0.choices', 'Class 8, Class 9, Class 10, Class 11, Class 12')
            // Option 3: 4th top-level option via + Add Block (with welcome selected) -> auto-switches menu to Interactive List
            ->call('selectCanvasNode', 'welcome')
            ->call('addCanvasBlock', 'handoff')
            ->set('chatButtons.3.title', 'Call Office')
            ->set('chatButtons.3.handoff_message', 'Our team will call you shortly.')
            // Drag & save custom canvas positions
            ->call('updateCanvasPositions', [
                'trigger' => ['x' => 40, 'y' => 180],
                'welcome' => ['x' => 320, 'y' => 160],
            ])
            ->call('save')
            ->assertHasNoErrors();

        $component->call('publish')->assertHasNoErrors();

        $form = WhatsAppInchatForm::query()->where('trigger_word', 'sim2027')->firstOrFail();
        $form->load('rootButtons.children');
        $this->assertSame('published', $form->status);
        $this->assertCount(4, $form->rootButtons);
        $this->assertCount(2, $form->rootButtons[0]->children);
        $this->assertSame(['x' => 40, 'y' => 180], $form->canvas_layout['trigger'] ?? null);

        // Simulate 10-step WhatsApp conversation end-to-end
        $phone = '919876509999';
        $storedPhone = app(StudentWhatsAppThreadService::class)->normalizePhoneForStorage($phone);
        MetaWhatsAppMessage::query()->create([
            'phone' => $storedPhone,
            'direction' => MetaWhatsAppMessageDirection::Inbound,
            'status' => MetaWhatsAppMessageStatus::Received,
            'body' => 'sim2027',
            'message_timestamp' => now(),
        ]);

        $service = app(WhatsAppChatPathService::class);

        // Step 1: Parent triggers flow -> receives 4-option Interactive List
        $this->assertTrue($service->handleInbound($phone, ['message_type' => 'text', 'body_preview' => 'sim2027'], ['type' => 'text', 'text' => ['body' => 'sim2027']], 'wamid.s.1'));

        $neetBtn = $form->rootButtons[1];
        // Step 2: Parent picks "NEET" from list -> gets Q1
        $this->assertTrue($service->handleInbound($phone, ['message_type' => 'interactive'], [
            'type' => 'interactive',
            'interactive' => ['type' => 'list_reply', 'list_reply' => ['id' => 'chatbtn:'.$neetBtn->id, 'title' => 'NEET']],
        ], 'wamid.s.2'));

        // Step 3-6: Parent answers all 4 questions (note Q3 & Q4 were swapped via moveChatQuestion)
        foreach ([
            ['wamid.s.3', 'Rohan Mehta'],
            ['wamid.s.4', 'Suresh Mehta'],
            ['wamid.s.5', '650+'],
            ['wamid.s.6', '9876509999'],
        ] as [$wamid, $answer]) {
            $this->assertTrue($service->handleInbound($phone, [
                'message_type' => 'text',
                'body_preview' => $answer,
            ], ['type' => 'text', 'text' => ['body' => $answer]], $wamid));
        }

        // Verify lead & student created cleanly in CRM
        $student = Student::query()->where('name', 'Rohan Mehta')->first();
        $this->assertNotNull($student);
        $this->assertSame('Suresh Mehta', $student->father_name);

        $enquiry = Enquiry::query()->where('student_id', $student->id)->first();
        $this->assertNotNull($enquiry);
        $this->assertSame('NEET', $enquiry->leadsquared_meta['stream'] ?? null);
        $this->assertSame($admin->id, $enquiry->meeting_with_user_id);

        // Step 7-10: Second parent triggers via contains-keyword "simulation" -> JEE -> Class 11
        $phone2 = '919876508888';
        MetaWhatsAppMessage::query()->create([
            'phone' => app(StudentWhatsAppThreadService::class)->normalizePhoneForStorage($phone2),
            'direction' => MetaWhatsAppMessageDirection::Inbound,
            'status' => MetaWhatsAppMessageStatus::Received,
            'body' => 'need simulation details',
            'message_timestamp' => now(),
        ]);
        $this->assertTrue($service->handleInbound($phone2, ['message_type' => 'text', 'body_preview' => 'need simulation details'], ['type' => 'text', 'text' => ['body' => 'need simulation details']], 'wamid.s.7'));

        $jeeBtn = $form->rootButtons[0];
        $class11Btn = $jeeBtn->children[0];
        $this->assertTrue($service->handleInbound($phone2, ['message_type' => 'interactive'], [
            'type' => 'interactive',
            'interactive' => ['type' => 'list_reply', 'list_reply' => ['id' => 'chatbtn:'.$jeeBtn->id, 'title' => 'JEE']],
        ], 'wamid.s.8'));
        $this->assertTrue($service->handleInbound($phone2, ['message_type' => 'interactive'], [
            'type' => 'interactive',
            'interactive' => ['type' => 'button_reply', 'button_reply' => ['id' => 'chatbtn:'.$class11Btn->id, 'title' => 'Class 11']],
        ], 'wamid.s.9'));
        $this->assertTrue($service->handleInbound($phone2, ['message_type' => 'text', 'body_preview' => 'Ananya Gupta'], ['type' => 'text', 'text' => ['body' => 'Ananya Gupta']], 'wamid.s.10'));

        $funnel = app(WhatsAppFlowReplyList::class)->funnelStats($form->id);
        $this->assertSame(2, $funnel['started']);
        $this->assertSame(2, $funnel['completed']);
    }

    public function test_interconnected_workflows_jump_from_one_flow_to_another_end_to_end(): void
    {
        $this->configureMeta();

        $seq = 0;
        Http::fake([
            'https://graph.facebook.com/*' => function () use (&$seq) {
                $seq++;

                return Http::response([
                    'messaging_product' => 'whatsapp',
                    'messages' => [['id' => 'wamid.jump.'.$seq]],
                ], 200);
            },
        ]);

        Role::findOrCreate(RoleName::SuperAdmin->value, 'web');
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole(RoleName::SuperAdmin->value);

        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        // Flow 2: Target IIT-JEE Flow
        Livewire::test(ManageWhatsAppInchatForms::class)
            ->call('startNewFlow')
            ->set('flowWord', 'iitjee')
            ->set('flowName', 'IIT-JEE Flow')
            ->set('flowStream', 'JEE')
            ->set('chatWelcome', 'Welcome to IIT-JEE! Pick your batch:')
            ->set('chatThanks', 'Thanks for choosing IIT-JEE!')
            ->set('chatButtons.0.title', 'Class 11 JEE')
            ->set('chatButtons.0.action', 'questions')
            ->set('chatButtons.0.questions.0.label', 'Student name?')
            ->set('chatButtons.0.questions.0.saves_as', 'child_name')
            ->call('publish')
            ->assertHasNoErrors();

        $jeeFlow = WhatsAppInchatForm::query()->where('trigger_word', 'iitjee')->firstOrFail();

        // Flow 1: Main Admission Flow jumping to Flow 2 on button tap
        Livewire::test(ManageWhatsAppInchatForms::class)
            ->call('startNewFlow')
            ->set('flowWord', 'main2027')
            ->set('flowName', 'Main Admission')
            ->set('chatWelcome', 'Which track are you looking for?')
            ->set('chatButtons.0.title', 'IIT-JEE')
            ->set('chatButtons.0.action', 'jump_flow')
            ->set('chatButtons.0.target_form_id', $jeeFlow->id)
            ->call('publish')
            ->assertHasNoErrors();

        $mainFlow = WhatsAppInchatForm::query()->where('trigger_word', 'main2027')->firstOrFail();
        $mainFlow->load('rootButtons');
        $jumpBtn = $mainFlow->rootButtons[0];
        $this->assertSame('jump_flow', $jumpBtn->action);
        $this->assertSame($jeeFlow->id, $jumpBtn->target_form_id);

        $phone = '919876507777';
        MetaWhatsAppMessage::query()->create([
            'phone' => app(StudentWhatsAppThreadService::class)->normalizePhoneForStorage($phone),
            'direction' => MetaWhatsAppMessageDirection::Inbound,
            'status' => MetaWhatsAppMessageStatus::Received,
            'body' => 'main2027',
            'message_timestamp' => now(),
        ]);

        $service = app(WhatsAppChatPathService::class);
        $this->assertTrue($service->handleInbound($phone, ['message_type' => 'text', 'body_preview' => 'main2027'], ['type' => 'text', 'text' => ['body' => 'main2027']], 'wamid.j.1'));

        // Tap "IIT-JEE" -> jumps to Flow 2 and sends Flow 2's welcome message
        $this->assertTrue($service->handleInbound($phone, ['message_type' => 'interactive'], [
            'type' => 'interactive',
            'interactive' => ['type' => 'button_reply', 'button_reply' => ['id' => 'chatbtn:'.$jumpBtn->id, 'title' => 'IIT-JEE']],
        ], 'wamid.j.2'));

        Http::assertSent(fn ($req): bool => str_contains((string) data_get($req->data(), 'interactive.body.text', ''), 'Welcome to IIT-JEE!'));

        // Tap Flow 2's "Class 11 JEE" button -> answer name -> saves lead with Stream = JEE
        $jeeFlow->load('rootButtons');
        $this->assertTrue($service->handleInbound($phone, ['message_type' => 'interactive'], [
            'type' => 'interactive',
            'interactive' => ['type' => 'button_reply', 'button_reply' => ['id' => 'chatbtn:'.$jeeFlow->rootButtons[0]->id, 'title' => 'Class 11 JEE']],
        ], 'wamid.j.3'));

        $this->assertTrue($service->handleInbound($phone, ['message_type' => 'text', 'body_preview' => 'Kabir Singh'], ['type' => 'text', 'text' => ['body' => 'Kabir Singh']], 'wamid.j.4'));

        $student = Student::query()->where('name', 'Kabir Singh')->first();
        $this->assertNotNull($student);
        $enquiry = Enquiry::query()->where('student_id', $student->id)->first();
        $this->assertSame('JEE', $enquiry->leadsquared_meta['stream'] ?? null);
    }
}
