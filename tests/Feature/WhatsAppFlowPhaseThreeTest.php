<?php

namespace Tests\Feature;

use App\Enums\MetaWhatsAppMessageDirection;
use App\Enums\MetaWhatsAppMessageStatus;
use App\Enums\RoleName;
use App\Filament\Pages\ManageWhatsAppInchatForms;
use App\Models\MetaWhatsAppMessage;
use App\Models\Setting;
use App\Models\User;
use App\Models\WhatsAppChatButton;
use App\Models\WhatsAppInchatForm;
use App\Services\StudentWhatsAppThreadService;
use App\Services\WhatsAppChatPathService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class WhatsAppFlowPhaseThreeTest extends TestCase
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

    public function test_welcome_fallback_and_button_location_pin_work_end_to_end(): void
    {
        $this->configureMeta();

        Http::fake([
            'https://graph.facebook.com/*' => Http::response([
                'messaging_product' => 'whatsapp',
                'messages' => [['id' => 'wamid.p3.1']],
            ], 200),
        ]);

        Role::findOrCreate(RoleName::SuperAdmin->value, 'web');
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole(RoleName::SuperAdmin->value);

        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(ManageWhatsAppInchatForms::class)
            ->call('startNewFlow')
            ->set('flowWord', 'hello')
            ->set('flowName', 'Welcome & Campus Pin')
            ->set('flowWelcomeFallback', true)
            ->set('chatWelcome', 'Welcome! Tap Campus Location below.')
            ->set('chatThanks', 'Thanks!')
            ->set('chatFallback', 'Please tap a button.')
            ->set('chatButtons.0.title', 'Campus Location')
            ->set('chatButtons.0.action', 'handoff')
            ->set('chatButtons.0.handoff_message', 'See you on campus!')
            ->set('chatButtons.0.location_name', 'Main Campus')
            ->set('chatButtons.0.location_address', 'Rohta, Agra')
            ->set('chatButtons.0.location_lat', '27.1767')
            ->set('chatButtons.0.location_lng', '78.0081')
            ->call('publish');

        $form = WhatsAppInchatForm::query()->where('trigger_word', 'hello')->first();
        $this->assertNotNull($form);
        $this->assertTrue($form->is_welcome_fallback);

        $button = WhatsAppChatButton::query()->where('whatsapp_inchat_form_id', $form->id)->first();
        $this->assertNotNull($button);
        $this->assertSame('Main Campus', $button->location_name);

        $storedPhone = app(StudentWhatsAppThreadService::class)->normalizePhoneForStorage('919876503333');
        MetaWhatsAppMessage::query()->create([
            'phone' => $storedPhone,
            'direction' => MetaWhatsAppMessageDirection::Inbound,
            'status' => MetaWhatsAppMessageStatus::Received,
            'body' => 'random greeting text',
            'message_timestamp' => now(),
        ]);

        $service = app(WhatsAppChatPathService::class);

        // 1. Brand-new contact sends unrelated greeting -> welcome fallback triggers
        $handled = $service->handleInbound('919876503333', [
            'message_type' => 'text',
            'body_preview' => 'random greeting text',
        ], ['type' => 'text', 'text' => ['body' => 'random greeting text']], 'wamid.in.p3.1');
        $this->assertTrue($handled);

        // 2. Tap "Campus Location" -> sends Meta location pin + handoff text
        $service->handleInbound('919876503333', ['message_type' => 'interactive'], [
            'type' => 'interactive',
            'interactive' => ['type' => 'button_reply', 'button_reply' => ['id' => 'chatbtn:'.$button->id, 'title' => 'Campus Location']],
        ], 'wamid.in.p3.2');

        Http::assertSent(function ($request): bool {
            $data = $request->data();

            return ($data['type'] ?? null) === 'location'
                && data_get($data, 'location.name') === 'Main Campus'
                && (float) data_get($data, 'location.latitude') === 27.1767;
        });

        // 3. Another unrelated greeting within 24h does NOT re-trigger welcome fallback (cooldown)
        $handledAgain = $service->handleInbound('919876503333', [
            'message_type' => 'text',
            'body_preview' => 'another message later',
        ], ['type' => 'text', 'text' => ['body' => 'another message later']], 'wamid.in.p3.3');
        $this->assertFalse($handledAgain);

        // 4. Visual Flow Builder renders cleanly and saves custom positions, blocks, and wires
        Livewire::test(ManageWhatsAppInchatForms::class)
            ->call('editFlow', $form->id)
            ->assertSee('How it works')
            ->assertSee('Fit')
            ->assertSee('Lead &amp; Counselor Settings', false)
            ->call('updateCanvasPositions', ['trigger' => ['x' => 80, 'y' => 140]])
            ->call('selectCanvasNode', 'btn_0', 0)
            ->assertSet('canvasDrawerOpen', true)
            ->call('closeCanvasDrawer')
            ->assertSet('canvasDrawerOpen', false)
            ->call('connectCanvasWire', 'btn_0', 'ending')
            ->call('disconnectCanvasWire', 'btn_0', 'ending')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(['x' => 80, 'y' => 140], $form->refresh()->canvas_layout['trigger'] ?? null);
    }

    public function test_flow_builder_full_ui_lifecycle_canvas_buttons_draft_publish_and_toggle(): void
    {
        Role::findOrCreate(RoleName::SuperAdmin->value, 'web');
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole(RoleName::SuperAdmin->value);

        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $component = Livewire::test(ManageWhatsAppInchatForms::class)
            ->call('startNewFlow')
            ->set('flowWord', 'jee2027')
            ->set('flowName', 'JEE 2027 Coaching')
            ->set('flowKeywords', 'jee, iit, scholarship')
            ->set('flowStream', 'JEE')
            ->set('chatWelcome', 'Welcome to JEE Admissions!')
            ->set('chatThanks', 'Thank you! Counselor will call.')
            ->set('chatFallback', 'Please tap one option.')
            ->set('chatButtons.0.title', 'Batch Info')
            ->set('chatButtons.0.action', 'questions')
            ->call('addLeadQuestion', 0, 'child_name')
            ->call('setBuilderView', 'canvas')
            ->assertSee('How it works')
            ->assertSee('Batch Info')
            ->call('selectCanvasNode', 'welcome')
            ->assertSet('builderView', 'canvas')
            ->assertSet('canvasSelectedNode', 'welcome')
            ->assertSee('Welcome Message &amp; Options', false)
            ->call('addChatButton')
            ->set('chatButtons.1.title', 'Talk to Office')
            ->set('chatButtons.1.action', 'handoff')
            ->set('chatButtons.1.handoff_message', 'Call us at 9999999999.')
            ->call('selectCanvasNode', 'btn_1', 1)
            ->assertSet('previewButton', 1)
            ->call('save')
            ->assertHasNoErrors();

        $form = WhatsAppInchatForm::query()->where('trigger_word', 'jee2027')->first();
        $this->assertNotNull($form);
        $this->assertSame('draft', $form->status);

        $component->call('publish')->assertHasNoErrors();

        $form->refresh();
        $this->assertSame('published', $form->status);
        $this->assertTrue((bool) $form->enabled);
        $this->assertSame('JEE', $form->default_stream);
        $titles = $form->chatButtons()->pluck('title')->all();
        $this->assertContains('Batch Info', $titles);
        $this->assertContains('Talk to Office', $titles);

        $component->call('setFlowEnabled', $form->id, false);
        $this->assertFalse((bool) $form->refresh()->enabled);

        $component->call('setFlowEnabled', $form->id, true);
        $this->assertTrue((bool) $form->refresh()->enabled);
    }

    public function test_flow_supports_up_to_ten_options_and_auto_sends_interactive_list_for_four_or_more(): void
    {
        $this->configureMeta();

        Http::fake([
            'https://graph.facebook.com/*' => Http::response([
                'messaging_product' => 'whatsapp',
                'messages' => [['id' => 'wamid.list.menu.1']],
            ], 200),
        ]);

        Role::findOrCreate(RoleName::SuperAdmin->value, 'web');
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole(RoleName::SuperAdmin->value);

        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(ManageWhatsAppInchatForms::class)
            ->call('startNewFlow')
            ->set('flowWord', 'courses2027')
            ->set('flowName', 'All Courses')
            ->set('chatWelcome', 'Pick any course:')
            ->set('chatThanks', 'Thanks!')
            ->set('chatFallback', 'Please pick one.')
            ->call('addCanvasBlock', 'questions')
            ->set('chatButtons.3.title', 'Foundation 9')
            ->call('addCanvasBlock', 'questions')
            ->set('chatButtons.4.title', 'Foundation 10')
            ->call('publish')
            ->assertHasNoErrors();

        $form = WhatsAppInchatForm::query()->where('trigger_word', 'courses2027')->firstOrFail();
        $this->assertCount(5, $form->rootButtons);

        $storedPhone = app(StudentWhatsAppThreadService::class)->normalizePhoneForStorage('919876504444');
        MetaWhatsAppMessage::query()->create([
            'phone' => $storedPhone,
            'direction' => MetaWhatsAppMessageDirection::Inbound,
            'status' => MetaWhatsAppMessageStatus::Received,
            'body' => 'courses2027',
            'message_timestamp' => now(),
        ]);

        $service = app(WhatsAppChatPathService::class);
        $service->handleInbound('919876504444', [
            'message_type' => 'text',
            'body_preview' => 'courses2027',
        ], ['type' => 'text', 'text' => ['body' => 'courses2027']], 'wamid.in.list.1');

        Http::assertSent(function ($request): bool {
            $data = $request->data();

            return ($data['type'] ?? null) === 'interactive'
                && data_get($data, 'interactive.type') === 'list'
                && count((array) data_get($data, 'interactive.action.sections.0.rows', [])) === 5;
        });
    }

    public function test_delete_sub_button_and_clear_video_attachment_reset_drawer_cleanly(): void
    {
        Role::findOrCreate(RoleName::SuperAdmin->value, 'web');
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole(RoleName::SuperAdmin->value);

        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(ManageWhatsAppInchatForms::class)
            ->call('startNewFlow')
            ->assertCount('chatButtons', 2)
            ->set('flowWord', 'I want admission in IIT JEE or NEET')
            ->set('flowName', 'Phrase Trigger Flow')
            ->call('publish')
            ->assertHasNoErrors();

        $phraseForm = WhatsAppInchatForm::query()->where('trigger_word', 'i want admission in iit jee or neet')->first();
        $this->assertNotNull($phraseForm);

        Livewire::test(ManageWhatsAppInchatForms::class)
            ->call('startNewFlow')
            ->call('loadCoachingSample')
            ->call('selectCanvasNode', 'btn_0_2', 0, true)
            ->assertSet('canvasDrawerOpen', true)
            ->assertSet('canvasSelectedNode', 'btn_0_2')
            ->call('removeNextButton', '0', 2)
            ->assertSet('canvasDrawerOpen', false)
            ->assertSet('canvasSelectedNode', 'btn_0')
            ->set('chatButtons.0.video_name', 'tour.mp4')
            ->call('clearButtonFile', '0', 'video')
            ->assertSet('chatButtons.0.video_name', '')
            ->assertSet('chatButtons.0.video_clear', true);
    }
}
