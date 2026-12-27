<?php

namespace Tests\Feature;

use App\Enums\DurationType;
use App\Enums\LeadSource;
use App\Enums\MetaWhatsAppMessageDirection;
use App\Enums\RoleName;
use App\Enums\StudentStatus;
use App\Enums\VisitStatus;
use App\Filament\Pages\LeadWhatsAppInboxPage;
use App\Filament\Pages\WhatsAppInboxPage;
use App\Livewire\WhatsAppInboxThread;
use App\Filament\Resources\WhatsAppCampaigns\WhatsAppCampaignResource;
use App\Models\Course;
use App\Models\Enquiry;
use App\Models\MetaWhatsAppMessage;
use App\Models\Student;
use App\Models\User;
use App\Models\WhatsAppInboxView;
use App\Models\Setting;
use App\Models\WhatsAppCampaign;
use App\Services\MetaWhatsAppMediaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class WhatsAppInboxPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_inbox_thread_name_is_registered_for_the_server(): void
    {
        $finder = app('livewire.finder');
        $registered = (new \ReflectionProperty($finder, 'classComponents'))->getValue($finder);

        $this->assertSame(WhatsAppInboxThread::class, $registered['whatsapp-inbox-thread'] ?? null);
    }

    public function test_selecting_conversation_loads_messages_without_error(): void
    {
        Http::fake();

        $admin = $this->createSuperAdmin();

        $student = Student::query()->create([
            'name' => 'Kapil',
            'mobile' => '8320936486',
            'status' => StudentStatus::Enquiry,
        ]);

        MetaWhatsAppMessage::query()->create([
            'wamid' => 'wamid.CHAT1',
            'direction' => 'outbound',
            'phone' => '918320936486',
            'student_id' => $student->id,
            'body_preview' => 'Dear Parent, attendance update for Kapil.',
            'message_type' => 'text',
            'status' => 'sent',
            'status_at' => now(),
        ]);

        $this->actingAs($admin);

        Livewire::test(WhatsAppInboxPage::class)
            ->call('selectConversation', '918320936486', $student->id)
            ->assertSet('selectedStudentId', $student->id)
            ->assertSet('selectedPhone', '918320936486')
            ->assertStatus(200);

        Http::assertNothingSent();
    }

    public function test_the_lead_inbox_shows_only_lead_chats_and_the_main_inbox_keeps_everyone(): void
    {
        Http::fake();

        $admin = $this->createSuperAdmin();

        $lead = Student::query()->create([
            'name' => 'Kapil Lead',
            'mobile' => '8320936486',
            'status' => StudentStatus::Enquiry,
        ]);

        $student = Student::query()->create([
            'name' => 'Sunil Student',
            'mobile' => '9811000091',
            'status' => StudentStatus::Enrolled,
        ]);

        MetaWhatsAppMessage::query()->create([
            'wamid' => 'wamid.LEAD1',
            'direction' => 'outbound',
            'phone' => '918320936486',
            'student_id' => $lead->id,
            'body_preview' => 'Scholarship registration for Kapil Lead.',
            'message_type' => 'text',
            'status' => 'sent',
            'status_at' => now(),
        ]);

        MetaWhatsAppMessage::query()->create([
            'wamid' => 'wamid.STUDENT1',
            'direction' => 'outbound',
            'phone' => '919811000091',
            'student_id' => $student->id,
            'body_preview' => 'Attendance update for Sunil Student.',
            'message_type' => 'text',
            'status' => 'sent',
            'status_at' => now(),
        ]);

        $this->actingAs($admin);

        Livewire::test(WhatsAppInboxPage::class)
            ->assertSee('Kapil Lead')
            ->assertSee('Sunil Student');

        Livewire::test(LeadWhatsAppInboxPage::class)
            ->assertSee('Kapil Lead')
            ->assertDontSee('Sunil Student')
            ->call('selectConversation', '919811000091', $student->id)
            ->assertSet('selectedPhone', null)
            ->assertSet('selectedStudentId', null)
            ->call('selectConversation', '918320936486', $lead->id)
            ->assertSet('selectedPhone', '918320936486')
            ->assertSet('selectedStudentId', $lead->id);
    }

    public function test_the_lead_inbox_can_filter_chats_by_lead_status(): void
    {
        Http::fake();

        $admin = $this->createSuperAdmin();

        $course = Course::query()->create([
            'name' => 'General',
            'code' => 'GEN-LEAD-STATUS',
            'duration' => 1,
            'duration_type' => DurationType::Years,
            'fee' => 0,
        ]);

        $followUp = Student::query()->create([
            'name' => 'Follow Up Lead',
            'mobile' => '9811000101',
            'status' => StudentStatus::Enquiry,
        ]);

        $notInterested = Student::query()->create([
            'name' => 'Stopped Lead',
            'mobile' => '9811000102',
            'status' => StudentStatus::Enquiry,
        ]);

        Enquiry::query()->create([
            'student_id' => $followUp->id,
            'enquiry_number' => 'ENQ-FOLLOW',
            'course_id' => $course->id,
            'lead_source' => LeadSource::Website,
            'latest_visit_status' => VisitStatus::FollowUpRequired,
        ]);

        Enquiry::query()->create([
            'student_id' => $notInterested->id,
            'enquiry_number' => 'ENQ-STOP',
            'course_id' => $course->id,
            'lead_source' => LeadSource::Website,
            'latest_visit_status' => VisitStatus::NotInterested,
        ]);

        foreach ([$followUp, $notInterested] as $student) {
            MetaWhatsAppMessage::query()->create([
                'wamid' => 'wamid.STATUS.'.$student->id,
                'direction' => 'outbound',
                'phone' => '91'.$student->mobile,
                'student_id' => $student->id,
                'body_preview' => 'Status check for '.$student->name,
                'message_type' => 'text',
                'status' => 'sent',
                'status_at' => now(),
            ]);
        }

        $this->actingAs($admin);

        Livewire::test(WhatsAppInboxPage::class)
            ->assertSee('Follow Up Lead')
            ->assertSee('Stopped Lead')
            ->assertDontSee('Follow-up Required')
            ->assertDontSee('Not Interested');

        Livewire::test(LeadWhatsAppInboxPage::class)
            ->assertSee('Follow-up Required')
            ->assertSee('Not Interested')
            ->call('setLeadStatusFilter', VisitStatus::NotInterested->value)
            ->assertSee('Stopped Lead')
            ->assertDontSee('Follow Up Lead');
    }

    public function test_selecting_conversation_renders_message_panel(): void
    {
        Http::fake();

        $admin = $this->createSuperAdmin();

        $student = Student::query()->create([
            'name' => 'Kapil',
            'mobile' => '8320936486',
            'status' => StudentStatus::Enquiry,
        ]);

        MetaWhatsAppMessage::query()->create([
            'wamid' => 'wamid.CHAT1',
            'direction' => 'outbound',
            'phone' => '918320936486',
            'student_id' => $student->id,
            'body_preview' => 'Dear Parent, attendance update for Kapil.',
            'message_type' => 'text',
            'status' => 'sent',
            'status_at' => now(),
        ]);

        $this->actingAs($admin);

        Livewire::test(WhatsAppInboxPage::class)
            ->call('selectConversation', '918320936486', $student->id)
            ->assertSet('selectedStudentId', $student->id)
            ->assertSee('Dear Parent, attendance update for Kapil.')
            ->assertSeeHtml('crm-wa-global-inbox__shell--chat-open')
            ->assertStatus(200);

        Livewire::test(WhatsAppInboxThread::class)
            ->call('openChat', '918320936486', $student->id)
            ->assertSet('selectedStudentId', $student->id)
            ->assertSet('selectedPhone', '918320936486')
            ->assertSee('Dear Parent, attendance update for Kapil.')
            ->assertSeeHtml('crm-wa-global-inbox__back')
            ->assertSeeHtml('crm-wa-inbox__compose')
            ->call('clearConversation')
            ->assertSet('selectedStudentId', null)
            ->assertSet('selectedPhone', null)
            ->assertSee('Select a chat')
            ->assertStatus(200);

        Http::assertNothingSent();
    }

    public function test_reply_pending_filter_shows_only_chats_waiting_for_a_reply(): void
    {
        Http::fake();

        $admin = $this->createSuperAdmin();

        $waiting = Student::query()->create([
            'name' => 'Waiting Parent',
            'mobile' => '9811000101',
            'status' => StudentStatus::Enquiry,
        ]);

        $answered = Student::query()->create([
            'name' => 'Answered Parent',
            'mobile' => '9811000102',
            'status' => StudentStatus::Enquiry,
        ]);

        MetaWhatsAppMessage::query()->create([
            'wamid' => 'wamid.WAIT-IN',
            'direction' => MetaWhatsAppMessageDirection::Inbound->value,
            'phone' => '919811000101',
            'student_id' => $waiting->id,
            'body_preview' => 'When is the next test?',
            'message_type' => 'text',
            'status' => 'received',
            'status_at' => now(),
        ]);

        MetaWhatsAppMessage::query()->create([
            'wamid' => 'wamid.ANS-OUT',
            'direction' => MetaWhatsAppMessageDirection::Outbound->value,
            'phone' => '919811000102',
            'student_id' => $answered->id,
            'body_preview' => 'Dear Parent, This is to inform you',
            'message_type' => 'text',
            'status' => 'sent',
            'status_at' => now()->subMinute(),
        ]);

        $this->actingAs($admin);

        Livewire::test(WhatsAppInboxPage::class)
            ->assertSet('listFilter', 'all')
            ->assertSee('Waiting Parent')
            ->assertSee('Answered Parent')
            ->assertSee('Reply pending')
            ->assertSee('When is the next test?')
            ->call('setListFilter', 'pending')
            ->assertSet('listFilter', 'pending')
            ->assertSee('Waiting Parent')
            ->assertSee('When is the next test?')
            ->assertDontSee('Answered Parent')
            ->assertDontSee('Dear Parent, This is to inform you')
            ->call('selectConversation', '919811000101', $waiting->id)
            ->assertSet('listFilter', 'pending')
            ->assertSee('Waiting Parent')
            ->assertSee('When is the next test?')
            ->assertStatus(200);
    }

    public function test_failed_filter_shows_only_chats_whose_last_school_send_failed(): void
    {
        Http::fake();

        $admin = $this->createSuperAdmin();

        $failed = Student::query()->create([
            'name' => 'Failed Parent',
            'mobile' => '9811000401',
            'status' => StudentStatus::Enquiry,
        ]);

        $delivered = Student::query()->create([
            'name' => 'Delivered Parent',
            'mobile' => '9811000402',
            'status' => StudentStatus::Enquiry,
        ]);

        MetaWhatsAppMessage::query()->create([
            'wamid' => 'wamid.FAIL-OUT',
            'direction' => MetaWhatsAppMessageDirection::Outbound->value,
            'phone' => '919811000401',
            'student_id' => $failed->id,
            'body_preview' => 'This homework never reached WhatsApp',
            'message_type' => 'text',
            'status' => 'failed',
            'status_at' => now(),
        ]);

        MetaWhatsAppMessage::query()->create([
            'wamid' => 'wamid.OK-OUT',
            'direction' => MetaWhatsAppMessageDirection::Outbound->value,
            'phone' => '919811000402',
            'student_id' => $delivered->id,
            'body_preview' => 'Dear Parent, homework reached this number',
            'message_type' => 'text',
            'status' => 'delivered',
            'status_at' => now()->subMinute(),
        ]);

        $this->actingAs($admin);

        Livewire::test(WhatsAppInboxPage::class)
            ->assertSet('listFilter', 'all')
            ->assertSee('Failed Parent')
            ->assertSee('Delivered Parent')
            ->assertSee('Failed')
            ->assertSee('Reply pending')
            ->call('setListFilter', 'failed')
            ->assertSet('listFilter', 'failed')
            ->assertSee('Failed Parent')
            ->assertSee('This homework never reached WhatsApp')
            ->assertDontSee('Delivered Parent')
            ->assertDontSee('Dear Parent, homework reached this number')
            ->call('selectConversation', '919811000401', $failed->id)
            ->assertSet('listFilter', 'failed')
            ->assertSeeHtml('crm-wa-global-inbox__shell--chat-open')
            ->assertSee('Failed Parent')
            ->call('clearConversation')
            ->assertSet('selectedPhone', null)
            ->assertSee('Failed Parent')
            ->assertStatus(200);
    }

    public function test_opening_a_chat_marks_it_read_and_keeps_failed(): void
    {
        Http::fake();

        $admin = User::factory()->create([
            'name' => 'Sunil Sharma',
            'is_active' => true,
        ]);
        $admin->assignRole(Role::findOrCreate(RoleName::SuperAdmin->value));

        $waiting = Student::query()->create([
            'name' => 'Waiting Parent',
            'mobile' => '9811000101',
            'status' => StudentStatus::Enquiry,
        ]);

        $failed = Student::query()->create([
            'name' => 'Failed Parent',
            'mobile' => '9811000401',
            'status' => StudentStatus::Enquiry,
        ]);

        $waitingMessage = MetaWhatsAppMessage::query()->create([
            'wamid' => 'wamid.SEEN-WAIT',
            'direction' => MetaWhatsAppMessageDirection::Inbound->value,
            'phone' => '919811000101',
            'student_id' => $waiting->id,
            'body_preview' => 'Please call me back',
            'message_type' => 'text',
            'status' => 'received',
            'status_at' => now()->subMinute(),
        ]);

        $failedMessage = MetaWhatsAppMessage::query()->create([
            'wamid' => 'wamid.SEEN-FAIL',
            'direction' => MetaWhatsAppMessageDirection::Outbound->value,
            'phone' => '919811000401',
            'student_id' => $failed->id,
            'body_preview' => 'This send did not go',
            'message_type' => 'text',
            'status' => 'failed',
            'status_at' => now(),
        ]);

        $this->actingAs($admin);

        Livewire::test(WhatsAppInboxPage::class)
            ->assertSee('Waiting Parent')
            ->assertSeeHtml('crm-wa-global-inbox__badge">Reply')
            ->call('setListFilter', 'pending')
            ->assertSee('Waiting Parent')
            ->assertSee('1 unread');

        Livewire::test(WhatsAppInboxThread::class)
            ->call('openChat', '919811000101', $waiting->id)
            ->assertSee('Seen by Sunil Sharma')
            ->call('openChat', '919811000101', $waiting->id);

        $this->assertSame(1, WhatsAppInboxView::query()->where('phone', '919811000101')->count());
        $this->assertDatabaseHas('whatsapp_inbox_views', [
            'phone' => '919811000101',
            'user_id' => $admin->id,
            'meta_whatsapp_message_id' => $waitingMessage->id,
        ]);
        $this->assertSame('received', $waitingMessage->fresh()->status);

        Livewire::test(WhatsAppInboxPage::class)
            ->assertSee('Waiting Parent')
            ->assertSee('Failed Parent')
            ->assertSee('Seen by Sunil Sharma')
            ->assertDontSeeHtml('crm-wa-global-inbox__badge">Reply')
            ->assertSeeHtml('crm-wa-global-inbox__badge--failed')
            ->call('setListFilter', 'pending')
            ->assertSee('0 unread')
            ->assertSee('No unread chats')
            ->assertDontSee('Waiting Parent')
            ->assertDontSee('Failed Parent');

        MetaWhatsAppMessage::query()->create([
            'wamid' => 'wamid.SEEN-WAIT-NEW',
            'direction' => MetaWhatsAppMessageDirection::Inbound->value,
            'phone' => '919811000101',
            'student_id' => $waiting->id,
            'body_preview' => 'I wrote again',
            'message_type' => 'text',
            'status' => 'received',
            'status_at' => now(),
        ]);

        Livewire::test(WhatsAppInboxPage::class)
            ->assertSee('I wrote again')
            ->assertDontSee('Seen by Sunil Sharma')
            ->call('setListFilter', 'pending')
            ->assertSee('Waiting Parent');

        Livewire::test(WhatsAppInboxThread::class)
            ->call('openChat', '919811000401', $failed->id)
            ->assertSee('Seen by Sunil Sharma');

        $this->assertSame('failed', $failedMessage->fresh()->status);
        $this->assertDatabaseHas('whatsapp_inbox_views', [
            'phone' => '919811000401',
            'user_id' => $admin->id,
            'meta_whatsapp_message_id' => $failedMessage->id,
        ]);

        Livewire::test(WhatsAppInboxPage::class)
            ->assertSee('Failed Parent')
            ->assertSeeHtml('crm-wa-global-inbox__badge--failed')
            ->call('setListFilter', 'failed')
            ->assertSee('Failed Parent')
            ->assertSee('Seen by Sunil Sharma')
            ->assertDontSee('Waiting Parent');
    }

    public function test_inbox_hides_page_back_and_long_hint_but_keeps_chats_and_filters(): void
    {
        Http::fake();
        $this->travelTo(now()->setTime(12, 0));

        Setting::setValue('site.name', 'Test Institute', 'general');
        Setting::setValue('crm.onboarding_completed', '1', 'crm');

        $admin = $this->createSuperAdmin();
        $this->actingAs($admin);

        $this->get(WhatsAppInboxPage::getUrl())
            ->assertOk()
            ->assertDontSee('fi-crm-back__link', false)
            ->assertDontSee('fi-crm-back__hint', false)
            ->assertDontSee('WhatsApp inbox — all recent chats', false)
            ->assertSee('Chats', false)
            ->assertSee('Reply pending', false)
            ->assertSee('Failed', false)
            ->assertSee('crm-wa-global-inbox__list-head', false)
            ->assertSee('crm-wa-global-inbox__filters', false)
            ->assertSee('pollInbox', false)
            ->assertSee('Select a chat', false)
            ->assertSee('whatsapp-inbox-thread', false)
            ->assertSee('crm-pwa-install-banner--admin', false);
    }

    public function test_poll_inbox_loads_new_inbound_without_clearing_an_empty_composer(): void
    {
        Http::fake();

        $admin = $this->createSuperAdmin();

        $student = Student::query()->create([
            'name' => 'Polling Parent',
            'mobile' => '9811000201',
            'status' => StudentStatus::Enquiry,
        ]);

        MetaWhatsAppMessage::query()->create([
            'wamid' => 'wamid.POLL-OUT',
            'direction' => MetaWhatsAppMessageDirection::Outbound->value,
            'phone' => '919811000201',
            'student_id' => $student->id,
            'body_preview' => 'School already messaged this parent.',
            'message_type' => 'text',
            'status' => 'sent',
            'status_at' => now()->subMinutes(2),
        ]);

        $this->actingAs($admin);

        $component = Livewire::test(WhatsAppInboxPage::class)
            ->call('selectConversation', '919811000201', $student->id)
            ->assertSee('School already messaged this parent.')
            ->assertDontSee('Can you send the timetable?')
            ->assertSet('listFilter', 'all');

        MetaWhatsAppMessage::query()->create([
            'wamid' => 'wamid.POLL-IN',
            'direction' => MetaWhatsAppMessageDirection::Inbound->value,
            'phone' => '919811000201',
            'student_id' => $student->id,
            'body_preview' => 'Can you send the timetable?',
            'message_type' => 'text',
            'status' => 'received',
            'status_at' => now(),
        ]);

        $component
            ->call('pollInbox')
            ->assertSet('listFilter', 'all')
            ->assertSee('Can you send the timetable?')
            ->assertStatus(200);
    }

    public function test_poll_inbox_skips_refresh_while_staff_is_composing_a_reply(): void
    {
        Http::fake();

        $admin = $this->createSuperAdmin();

        $student = Student::query()->create([
            'name' => 'Draft Parent',
            'mobile' => '9811000202',
            'status' => StudentStatus::Enquiry,
        ]);

        MetaWhatsAppMessage::query()->create([
            'wamid' => 'wamid.DRAFT-IN',
            'direction' => MetaWhatsAppMessageDirection::Inbound->value,
            'phone' => '919811000202',
            'student_id' => $student->id,
            'body_preview' => 'Please call me back.',
            'message_type' => 'text',
            'status' => 'received',
            'status_at' => now()->subMinute(),
        ]);

        $this->actingAs($admin);

        $component = Livewire::test(WhatsAppInboxThread::class)
            ->call('openChat', '919811000202', $student->id)
            ->set('metaReplyText', 'Draft reply still typing')
            ->assertSee('Please call me back.')
            ->assertDontSee('New inbound while typing');

        MetaWhatsAppMessage::query()->create([
            'wamid' => 'wamid.DRAFT-IN-2',
            'direction' => MetaWhatsAppMessageDirection::Inbound->value,
            'phone' => '919811000202',
            'student_id' => $student->id,
            'body_preview' => 'New inbound while typing',
            'message_type' => 'text',
            'status' => 'received',
            'status_at' => now(),
        ]);

        $component
            ->call('pollThread')
            ->assertSet('metaReplyText', 'Draft reply still typing')
            ->assertDontSee('New inbound while typing')
            ->assertSee('Please call me back.')
            ->assertStatus(200);
    }

    public function test_unknown_number_conversation_opens_in_inbox(): void
    {
        Http::fake();

        $admin = $this->createSuperAdmin();

        MetaWhatsAppMessage::query()->create([
            'wamid' => 'wamid.UNKNOWN1',
            'direction' => MetaWhatsAppMessageDirection::Inbound->value,
            'phone' => '919111222333',
            'student_id' => null,
            'body_preview' => 'Hi school, I need admission info',
            'message_type' => 'text',
            'status' => 'received',
            'status_at' => now(),
        ]);

        $this->actingAs($admin);

        Livewire::test(WhatsAppInboxPage::class)
            ->assertSee('Unknown contact')
            ->assertSee('Hi school, I need admission info')
            ->call('selectConversation', '919111222333')
            ->assertSet('selectedPhone', '919111222333')
            ->assertSet('selectedStudentId', null)
            ->assertSee('Hi school, I need admission info')
            ->assertStatus(200);
    }

    public function test_staff_number_shows_staff_name_not_unknown(): void
    {
        Http::fake();

        Setting::setValue('meta_whatsapp.enabled', '1', 'meta_whatsapp');
        Setting::setValue('meta_whatsapp.phone_number_id', '1234567890', 'meta_whatsapp');
        Setting::setValue('meta_whatsapp.access_token', Crypt::encryptString('meta-token'), 'meta_whatsapp');

        $admin = $this->createSuperAdmin();

        User::factory()->create([
            'name' => 'Rohit Pal',
            'mobile' => '8109432345',
            'is_active' => true,
        ]);

        MetaWhatsAppMessage::query()->create([
            'wamid' => 'wamid.STAFFCHAT',
            'direction' => MetaWhatsAppMessageDirection::Inbound->value,
            'phone' => '918109432345',
            'student_id' => null,
            'body_preview' => 'Hello this is me',
            'message_type' => 'text',
            'status' => 'received',
            'status_at' => now(),
        ]);

        $this->actingAs($admin);

        Livewire::test(WhatsAppInboxPage::class)
            ->assertSee('Rohit Pal')
            ->assertSee('Staff')
            ->assertDontSee('Unknown contact');

        Livewire::test(WhatsAppInboxThread::class)
            ->call('openChat', '918109432345')
            ->assertSee('Rohit Pal')
            ->assertSee('Staff')
            ->assertSet('metaSessionOpen', true)
            ->assertSee('Type a message')
            ->assertSee('wire:model="metaReplyAttachment"', false)
            ->assertStatus(200);
    }

    public function test_inbound_parent_image_opens_with_reply_composer_in_inbox(): void
    {
        Http::fake();
        Storage::fake(MetaWhatsAppMediaService::DISK);

        Setting::setValue('meta_whatsapp.enabled', '1', 'meta_whatsapp');
        Setting::setValue('meta_whatsapp.phone_number_id', '1234567890', 'meta_whatsapp');
        Setting::setValue('meta_whatsapp.access_token', Crypt::encryptString('meta-token'), 'meta_whatsapp');

        $admin = $this->createSuperAdmin();

        $student = Student::query()->create([
            'name' => 'Amit Verma',
            'mobile' => '9876543210',
            'status' => StudentStatus::Enquiry,
        ]);

        MetaWhatsAppMessage::query()->create([
            'wamid' => 'wamid.IMAGEIN',
            'direction' => MetaWhatsAppMessageDirection::Inbound->value,
            'phone' => '919876543210',
            'student_id' => $student->id,
            'body_preview' => 'See this',
            'message_type' => 'image',
            'caption' => 'See this',
            'media_id' => 'media-parent-image',
            'status' => 'received',
            'payload' => [
                'type' => 'image',
                'image' => [
                    'id' => 'media-parent-image',
                    'mime_type' => 'image/jpeg',
                    'caption' => 'See this',
                ],
            ],
            'status_at' => now()->subMinutes(10),
        ]);

        $this->actingAs($admin);

        Livewire::test(WhatsAppInboxThread::class)
            ->call('openChat', '919876543210', $student->id)
            ->assertSet('selectedStudentId', $student->id)
            ->assertSet('metaSessionOpen', true)
            ->assertSee('Amit Verma')
            ->assertSee('Type a message')
            ->assertSee('Profile')
            ->assertSee('wire:model="metaReplyAttachment"', false)
            ->assertSee('24h open')
            ->assertStatus(200);
    }

    public function test_inbound_parent_image_downloads_on_thread_open(): void
    {
        Http::fake([
            'https://graph.facebook.com/*' => Http::sequence()
                ->push(['url' => 'https://cdn.example.com/parent.jpg', 'mime_type' => 'image/jpeg'])
                ->push('parent-image-bytes', 200),
            'https://cdn.example.com/*' => Http::response('parent-image-bytes', 200),
        ]);
        Storage::fake(MetaWhatsAppMediaService::DISK);

        Setting::setValue('meta_whatsapp.enabled', '1', 'meta_whatsapp');
        Setting::setValue('meta_whatsapp.phone_number_id', '1234567890', 'meta_whatsapp');
        Setting::setValue('meta_whatsapp.access_token', Crypt::encryptString('meta-token'), 'meta_whatsapp');

        $admin = $this->createSuperAdmin();

        $student = Student::query()->create([
            'name' => 'Amit Verma',
            'mobile' => '9876543210',
            'status' => StudentStatus::Enquiry,
        ]);

        MetaWhatsAppMessage::query()->create([
            'wamid' => 'wamid.IMAGEIN3',
            'direction' => MetaWhatsAppMessageDirection::Inbound->value,
            'phone' => '919876543210',
            'student_id' => $student->id,
            'body_preview' => 'See this',
            'message_type' => 'image',
            'caption' => 'See this',
            'media_id' => 'media-parent-image',
            'status' => 'received',
            'payload' => [
                'type' => 'image',
                'image' => [
                    'id' => 'media-parent-image',
                    'mime_type' => 'image/jpeg',
                    'caption' => 'See this',
                ],
            ],
            'status_at' => now()->subMinutes(10),
        ]);

        $this->actingAs($admin);

        Livewire::test(WhatsAppInboxThread::class)
            ->call('openChat', '919876543210', $student->id)
            ->assertSee('Loading photo')
            ->call('refreshThreadMedia')
            ->assertSee('crm-wa-bubble__image', false)
            ->assertStatus(200);
    }

    public function test_inbound_parent_image_with_stored_file_renders_preview(): void
    {
        Http::fake();
        Storage::fake(MetaWhatsAppMediaService::DISK);
        Storage::disk(MetaWhatsAppMediaService::DISK)->put('whatsapp-media/parent-photo.jpg', 'image-bytes');

        $admin = $this->createSuperAdmin();

        $student = Student::query()->create([
            'name' => 'Amit Verma',
            'mobile' => '9876543210',
            'status' => StudentStatus::Enquiry,
        ]);

        MetaWhatsAppMessage::query()->create([
            'wamid' => 'wamid.IMAGEIN2',
            'direction' => MetaWhatsAppMessageDirection::Inbound->value,
            'phone' => '919876543210',
            'student_id' => $student->id,
            'body_preview' => 'See this',
            'message_type' => 'image',
            'caption' => 'See this',
            'media_id' => 'media-parent-image',
            'media_path' => 'whatsapp-media/parent-photo.jpg',
            'media_mime_type' => 'image/jpeg',
            'status' => 'received',
            'status_at' => now()->subMinutes(10),
        ]);

        $this->actingAs($admin);

        Livewire::test(WhatsAppInboxThread::class)
            ->call('openChat', '919876543210', $student->id)
            ->assertSee('crm-wa-bubble__image', false)
            ->assertStatus(200);
    }

    protected function createSuperAdmin(): User
    {
        $role = Role::findOrCreate(RoleName::SuperAdmin->value);

        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);

        return $user;
    }

    public function test_inbox_can_select_manual_in_template_without_error(): void
    {
        Http::fake();

        Setting::setValue('meta_whatsapp.enabled', '1', 'meta_whatsapp');
        Setting::setValue('meta_whatsapp.phone_number_id', '1234567890', 'meta_whatsapp');
        Setting::setValue('meta_whatsapp.access_token', Crypt::encryptString('meta-token'), 'meta_whatsapp');

        $admin = $this->createSuperAdmin();

        $student = Student::query()->create([
            'name' => 'Amit Verma',
            'mobile' => '8109462946',
            'status' => StudentStatus::Enquiry,
        ]);

        $template = \App\Models\WhatsAppTemplate::query()->create([
            'name' => 'manual_in',
            'param_count' => 4,
            'param_mappings' => [null, null, null, null],
            'body' => 'Hi {{1}}, roll {{2}}, time {{3}}, date {{4}}',
            'is_active' => true,
            'provider_meta' => [
                'body_variables' => ['1', '2', '3', '4'],
                'meta_language' => 'en',
            ],
        ]);

        \App\Models\MetaWhatsAppTemplate::query()->create([
            'name' => 'manual_in',
            'language' => 'en',
            'status' => 'APPROVED',
            'param_count' => 4,
            'body' => 'Hi {{1}}, roll {{2}}, time {{3}}, date {{4}}',
            'is_active' => true,
            'synced_at' => now(),
            'provider_meta' => ['body_variables' => ['1', '2', '3', '4']],
        ]);

        MetaWhatsAppMessage::query()->create([
            'wamid' => 'wamid.CHAT1',
            'direction' => MetaWhatsAppMessageDirection::Inbound->value,
            'phone' => '918109462946',
            'student_id' => $student->id,
            'body_preview' => 'Hello',
            'message_type' => 'text',
            'status' => 'received',
            'status_at' => now()->subMinutes(5),
        ]);

        $this->actingAs($admin);

        Livewire::test(WhatsAppInboxThread::class)
            ->call('openChat', '918109462946', $student->id)
            ->set('sendWhatsAppTemplateId', $template->id)
            ->assertSet('sendWhatsAppTemplateParamCount', 4)
            ->assertSee('Send template')
            ->assertStatus(200);
    }

    public function test_inbox_can_send_manual_in_template(): void
    {
        Http::fake([
            'https://graph.facebook.com/*' => Http::response([
                'messages' => [['id' => 'wamid.OUT123']],
            ], 200),
        ]);

        Setting::setValue('meta_whatsapp.enabled', '1', 'meta_whatsapp');
        Setting::setValue('meta_whatsapp.phone_number_id', '1234567890', 'meta_whatsapp');
        Setting::setValue('meta_whatsapp.access_token', Crypt::encryptString('meta-token'), 'meta_whatsapp');

        $admin = $this->createSuperAdmin();

        $student = Student::query()->create([
            'name' => 'Amit Verma',
            'mobile' => '8109462946',
            'status' => StudentStatus::Enquiry,
        ]);

        $template = \App\Models\WhatsAppTemplate::query()->create([
            'name' => 'manual_in',
            'param_count' => 4,
            'param_mappings' => [null, null, null, null],
            'body' => 'Hi {{1}}, roll {{2}}, time {{3}}, date {{4}}',
            'is_active' => true,
            'provider_meta' => [
                'body_variables' => ['1', '2', '3', '4'],
                'meta_language' => 'en',
            ],
        ]);

        \App\Models\MetaWhatsAppTemplate::query()->create([
            'name' => 'manual_in',
            'language' => 'en',
            'status' => 'APPROVED',
            'param_count' => 4,
            'body' => 'Hi {{1}}, roll {{2}}, time {{3}}, date {{4}}',
            'is_active' => true,
            'synced_at' => now(),
            'provider_meta' => ['body_variables' => ['1', '2', '3', '4']],
        ]);

        MetaWhatsAppMessage::query()->create([
            'wamid' => 'wamid.CHAT1',
            'direction' => MetaWhatsAppMessageDirection::Inbound->value,
            'phone' => '918109462946',
            'student_id' => $student->id,
            'body_preview' => 'Hello',
            'message_type' => 'text',
            'status' => 'received',
            'status_at' => now()->subMinutes(5),
        ]);

        $this->actingAs($admin);

        $component = Livewire::test(WhatsAppInboxThread::class)
            ->call('openChat', '918109462946', $student->id)
            ->set('sendWhatsAppTemplateId', $template->id)
            ->set('sendWhatsAppTemplateParams', [
                0 => 'Amit Verma',
                1 => 'ROLL-1',
                2 => '12:06',
                3 => '07 Jul 2026',
            ])
            ->call('sendWhatsAppMessage');

        $campaign = WhatsAppCampaign::query()->latest('id')->first();

        $this->assertNotNull($campaign);
        $component->assertRedirect(WhatsAppCampaignResource::getUrl('view', ['record' => $campaign]));
    }
}
