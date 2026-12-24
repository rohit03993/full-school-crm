<?php

namespace Tests\Feature;

use App\Enums\MetaWhatsAppMessageDirection;
use App\Enums\MetaWhatsAppMessageStatus;
use App\Enums\RoleName;
use App\Enums\WhatsAppInchatAudience;
use App\Filament\Pages\ManageWhatsAppInchatForms;
use App\Models\MetaWhatsAppMessage;
use App\Models\Setting;
use App\Models\User;
use App\Models\WhatsAppChatButton;
use App\Models\WhatsAppChatSession;
use App\Models\WhatsAppInchatForm;
use App\Services\WhatsAppFlowReplyList;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class WhatsAppFlowPhaseTwoTest extends TestCase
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

    public function test_admin_can_save_phase2_nudge_settings_and_funnel_stats_and_nudge_command_work(): void
    {
        $this->configureMeta();

        Http::fake([
            'https://graph.facebook.com/*' => Http::response([
                'messaging_product' => 'whatsapp',
                'messages' => [['id' => 'wamid.nudge.1']],
            ], 200),
        ]);

        Role::findOrCreate(RoleName::SuperAdmin->value, 'web');
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole(RoleName::SuperAdmin->value);

        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(ManageWhatsAppInchatForms::class)
            ->call('startNewFlow')
            ->set('flowWord', 'scholar')
            ->set('flowName', 'Scholarship Bot')
            ->set('flowKeywords', 'scholarship, test')
            ->set('flowStream', 'JEE')
            ->set('flowAssignUserId', $admin->id)
            ->set('flowNudgeEnabled', true)
            ->set('flowNudgeMinutes', 30)
            ->set('flowNudgeMessage', 'Still interested in the scholarship test?')
            ->set('chatWelcome', 'Welcome! Choose one:')
            ->set('chatThanks', 'Thanks!')
            ->set('chatFallback', 'Please tap a button.')
            ->set('chatButtons.0.title', 'Apply Now')
            ->set('chatButtons.0.action', 'handoff')
            ->set('chatButtons.0.handoff_message', 'Counselor will call.')
            ->call('publish');

        $form = WhatsAppInchatForm::query()->where('trigger_word', 'scholar')->first();
        $this->assertNotNull($form);
        $this->assertTrue($form->nudge_enabled);
        $this->assertSame(30, $form->nudge_delay_minutes);
        $this->assertSame('Still interested in the scholarship test?', $form->nudge_message);
        $this->assertSame('JEE', $form->default_stream);
        $this->assertSame($admin->id, $form->assign_to_user_id);

        $button = WhatsAppChatButton::query()->where('whatsapp_inchat_form_id', $form->id)->first();

        // Create 3 sessions: 1 abandoned > 35m ago (waiting_button), 1 completed, 1 handoff
        $storedPhone = app(\App\Services\StudentWhatsAppThreadService::class)->normalizePhoneForStorage('919876502222');

        MetaWhatsAppMessage::query()->create([
            'phone' => $storedPhone,
            'direction' => MetaWhatsAppMessageDirection::Inbound,
            'status' => MetaWhatsAppMessageStatus::Received,
            'body' => 'scholarship',
            'message_timestamp' => now(),
        ]);

        $abandoned = WhatsAppChatSession::query()->create([
            'phone' => $storedPhone,
            'whatsapp_inchat_form_id' => $form->id,
            'whatsapp_chat_button_id' => null,
            'status' => 'waiting_button',
        ]);
        WhatsAppChatSession::query()->whereKey($abandoned->id)->update(['updated_at' => now()->subMinutes(40)]);

        WhatsAppChatSession::query()->create([
            'phone' => '9876502223',
            'whatsapp_inchat_form_id' => $form->id,
            'whatsapp_chat_button_id' => $button->id,
            'status' => 'done',
        ]);

        WhatsAppChatSession::query()->create([
            'phone' => '9876502224',
            'whatsapp_inchat_form_id' => $form->id,
            'whatsapp_chat_button_id' => $button->id,
            'status' => 'handoff',
        ]);

        // Funnel stats check
        $funnel = app(WhatsAppFlowReplyList::class)->funnelStats($form->id);
        $this->assertSame(3, $funnel['started']);
        $this->assertSame(2, $funnel['engaged']);
        $this->assertSame(1, $funnel['completed']);
        $this->assertSame(1, $funnel['handoff']);
        $this->assertSame(33.3, $funnel['conversion_rate']);

        // Run nudge command once -> sends 1 nudge & sets nudged_at
        Artisan::call('whatsapp:send-flow-nudges');
        $this->assertNotNull($abandoned->fresh()->nudged_at);
        Http::assertSentCount(1);

        // Run nudge command again -> sends 0 more (never spams)
        Artisan::call('whatsapp:send-flow-nudges');
        Http::assertSentCount(1);
    }
}
