<?php

namespace Tests\Feature;

use App\Enums\AdmissionStatus;
use App\Enums\CourseStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\Gender;
use App\Enums\LeadSource;
use App\Enums\LicenseFeature;
use App\Enums\LicensePlan;
use App\Enums\RoleName;
use App\Filament\Pages\ManageWhatsAppInchatForms;
use App\Models\Admission;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Setting;
use App\Models\Student;
use App\Models\User;
use App\Models\Visit;
use App\Models\WhatsAppChatButton;
use App\Models\WhatsAppChatQuestion;
use App\Services\EnquiryService;
use App\Services\LicenseService;
use App\Services\WhatsAppInchatFormService;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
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

    public function test_a_finished_chat_is_saved_on_a_student_who_is_already_admitted(): void
    {
        $this->configureWhatsApp();
        Role::query()->firstOrCreate(['name' => RoleName::Staff->value, 'guard_name' => 'web']);
        $staff = User::factory()->create(['is_active' => true]);
        $staff->assignRole(RoleName::Staff->value);
        $course = Course::query()->create([
            'name' => 'Class 9 Science',
            'code' => 'C9-7070',
            'programme_category' => 'coaching',
            'duration' => 12,
            'duration_type' => 'months',
            'fee' => 1000,
            'status' => CourseStatus::Active,
        ]);
        $enquiry = app(EnquiryService::class)->create([
            'name' => 'Old Student',
            'father_name' => 'Father Test',
            'date_of_birth' => '2012-01-01',
            'gender' => Gender::Male->value,
            'mobile' => '9876507070',
            'course_id' => $course->id,
            'meeting_with_user_id' => $staff->id,
            'discussion_summary' => 'Walk-in.',
            'visit_status' => 'interested',
        ], $staff, LeadSource::WalkIn);
        $admission = Admission::query()->create([
            'student_id' => $enquiry->student_id,
            'enquiry_id' => $enquiry->id,
            'admission_number' => 'ADM-7070',
            'status' => AdmissionStatus::Approved,
            'submitted_at' => now(),
        ]);
        Enrollment::query()->create([
            'student_id' => $enquiry->student_id,
            'admission_id' => $admission->id,
            'course_id' => $course->id,
            'enrollment_number' => 'ROLL-7070',
            'enrolled_at' => now(),
            'status' => EnrollmentStatus::Enrolled,
            'is_active' => true,
        ]);

        app(WhatsAppInchatFormService::class)->saveChat([
            'name' => 'Admission enquiry',
            'trigger_word' => 'admission',
            'welcome_message' => 'Which course do you want?',
            'thanks_message' => 'Thank you. We have received your details.',
            'fallback_message' => 'Please tap one of the buttons.',
            'buttons' => [[
                'title' => 'IIT-JEE',
                'action' => 'menu',
                'menu_message' => 'Choose a class.',
                'buttons' => [[
                    'title' => 'Class 11',
                    'action' => 'questions',
                    'questions' => [[
                        'label' => 'Your name',
                        'field_type' => 'short_text',
                        'saves_as' => 'child_name',
                        'is_required' => true,
                    ]],
                ]],
            ]],
        ], null, true);

        $jee = WhatsAppChatButton::query()->where('title', 'IIT-JEE')->first();
        $class = WhatsAppChatButton::query()->where('title', 'Class 11')->first();
        $sentCount = 0;
        Http::fake(function () use (&$sentCount) {
            $sentCount++;

            return Http::response(['messages' => [['id' => 'wamid.OUT.'.$sentCount]]], 200);
        });

        $this->postWebhook($this->textPayload('wamid.WORD', '919876507070', 'admission'));
        $this->postWebhook($this->buttonPayload('wamid.JEE', '919876507070', 'chatbtn:'.$jee->id, 'IIT-JEE'));
        $this->postWebhook($this->buttonPayload('wamid.C11', '919876507070', 'chatbtn:'.$class->id, 'Class 11'));
        $this->postWebhook($this->textPayload('wamid.NAME', '919876507070', 'Rohit'));

        $visit = Visit::query()->where('remarks', 'whatsapp_lead:wamid.NAME')->first();
        $this->assertNotNull($visit);
        $this->assertStringContainsString('Chose: IIT-JEE', (string) $visit->discussion_summary);
        $this->assertStringContainsString('Chose: Class 11', (string) $visit->discussion_summary);
        $this->assertStringContainsString('Your name: Rohit', (string) $visit->discussion_summary);
        $this->assertSame('Old Student', Student::query()->find($enquiry->student_id)?->name);
        $this->assertSame(1, \App\Models\Enquiry::query()->count());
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

        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole(Role::findOrCreate(RoleName::SuperAdmin->value));

        $this->postWebhook($this->textPayload('wamid.WORD2', '919876504040', 'admission'));
        $this->postWebhook($this->buttonPayload('wamid.OFFICE', '919876504040', 'chatbtn:'.$office->id, 'Talk to office'));
        $sent = count(Http::recorded());
        $this->postWebhook($this->textPayload('wamid.LATER', '919876504040', 'I am outside'));

        $this->assertDatabaseCount('enquiries', 0);
        $this->assertSame($sent, count(Http::recorded()));
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $admin->id,
            'notifiable_type' => User::class,
        ]);
    }

    public function test_marked_answers_fill_the_lead(): void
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
                'questions' => [
                    [
                        'label' => 'Your name',
                        'field_type' => 'short_text',
                        'saves_as' => 'child_name',
                        'is_required' => true,
                    ],
                    [
                        'label' => "Father's name",
                        'field_type' => 'short_text',
                        'saves_as' => 'father_name',
                        'is_required' => true,
                    ],
                    [
                        'label' => 'Date of birth',
                        'field_type' => 'date',
                        'saves_as' => 'date_of_birth',
                        'is_required' => true,
                    ],
                    [
                        'label' => 'Gender',
                        'field_type' => 'choices',
                        'saves_as' => 'gender',
                        'choices' => "Male\nFemale\nOther",
                        'is_required' => true,
                    ],
                ],
            ]],
        ], null, true);

        $button = WhatsAppChatButton::query()->where('title', 'Admission')->first();
        $gender = WhatsAppChatQuestion::query()->where('label', 'Gender')->first();

        Http::fake([
            'https://graph.facebook.com/v20.0/1234567890/messages' => Http::response([
                'messages' => [['id' => 'wamid.CHATOUT']],
            ], 200),
        ]);

        $this->postWebhook($this->textPayload('wamid.WORD4', '919876506060', 'admission'));
        $this->postWebhook($this->buttonPayload('wamid.TAP4', '919876506060', 'chatbtn:'.$button->id, 'Admission'));
        $this->postWebhook($this->textPayload('wamid.BADDAY', '919876506060', 'Riya Sharma'));
        $this->postWebhook($this->textPayload('wamid.FATHER', '919876506060', 'Amit Sharma'));
        $this->postWebhook($this->textPayload('wamid.BADDATE', '919876506060', '32-13-2012'));

        $this->assertDatabaseCount('enquiries', 0);

        $this->postWebhook($this->textPayload('wamid.DATE', '919876506060', '15-08-2012'));
        $this->postWebhook($this->buttonPayload('wamid.GENDER', '919876506060', 'chatopt:'.$gender->id.':0', 'Male'));

        $this->assertDatabaseHas('students', [
            'name' => 'Riya Sharma',
            'father_name' => 'Amit Sharma',
            'date_of_birth' => '2012-08-15 00:00:00',
            'gender' => 'male',
            'mobile' => '9876506060',
        ]);
    }

    public function test_new_flow_shows_where_each_answer_goes(): void
    {
        Role::query()->firstOrCreate(['name' => RoleName::SuperAdmin->value, 'guard_name' => 'web']);
        app(LicenseService::class)->save([
            'plan' => LicensePlan::Custom->value,
            'features' => [LicenseFeature::WhatsApp->value],
            'expires_at' => now()->addYear()->toDateString(),
        ]);

        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole(RoleName::SuperAdmin->value);
        $this->actingAs($admin);

        Livewire::test(ManageWhatsAppInchatForms::class)
            ->assertSee('A parent types a word, taps a button, and the answers fill a lead.')
            ->assertSee('Admission enquiry')
            ->assertSee('admission')
            ->assertSee('IIT-JEE')
            ->assertSee('Class 11')
            ->assertSee('Offline')
            ->assertDontSee('Campus visit')
            ->call('startNewFlow')
            ->call('setBuilderView', 'steps')
            ->assertSee('If they tap IIT-JEE')
            ->assertSee('Then Class 11, Class 12, Dropper')
            ->assertSee('Open the next buttons')
            ->call('previewNext', '0')
            ->assertSee("Child's name on the lead")
            ->assertSee("Add father's name", false)
            ->assertSee('Add date of birth')
            ->assertSee('Add course')
            ->call('addLeadQuestion', '0.buttons.0', 'father_name')
            ->assertSee("Father's name on the lead")
            ->call('addLeadQuestion', '0.buttons.0', 'date_of_birth')
            ->assertSee('Date of birth on the lead')
            ->call('addLeadQuestion', '0.buttons.0', 'course')
            ->assertSee('Course on the lead')
            ->assertSee('What the office gets')
            ->assertSee('WhatsApp then sends')
            ->assertSee('Then this opens')
            ->assertSee('Tap a button to see only that path.')
            ->assertDontSee('Then the office gets a bell.');
    }

    public function test_a_template_quick_reply_starts_the_same_chat_as_the_trigger_word(): void
    {
        $this->configureWhatsApp();
        $this->chat();

        Http::fake([
            'https://graph.facebook.com/v20.0/1234567890/messages' => Http::response([
                'messages' => [['id' => 'wamid.CHATOUT']],
            ], 200),
        ]);

        $this->postWebhook($this->templateButtonPayload('wamid.OTHER', '919876507070', 'Not now'));
        Http::assertNothingSent();

        $this->postWebhook($this->templateButtonPayload('wamid.TMPL', '919876507070', 'Admission'));

        Http::assertSent(function ($request): bool {
            $titles = collect(data_get($request->data(), 'interactive.action.buttons'))
                ->pluck('reply.title')
                ->all();

            return data_get($request->data(), 'interactive.type') === 'button'
                && $titles === ['Admission', 'Talk to office'];
        });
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

    public function test_a_button_opens_the_next_buttons_the_school_named(): void
    {
        $this->configureWhatsApp();

        $result = app(WhatsAppInchatFormService::class)->saveChat([
            'name' => 'Course help',
            'trigger_word' => 'jee',
            'welcome_message' => 'Which course?',
            'thanks_message' => 'Thank you. We have your details.',
            'fallback_message' => 'Please tap one of the buttons.',
            'buttons' => [[
                'title' => 'JEE',
                'action' => 'menu',
                'menu_message' => 'Choose one.',
                'buttons' => [
                    [
                        'title' => 'Syllabus',
                        'action' => 'menu',
                        'menu_message' => 'Which class?',
                        'buttons' => [[
                            'title' => 'Class 11',
                            'action' => 'questions',
                            'questions' => [[
                                'label' => 'Your name',
                                'field_type' => 'short_text',
                                'saves_as' => 'child_name',
                                'is_required' => true,
                            ]],
                        ]],
                    ],
                    [
                        'title' => 'Last year rank',
                        'action' => 'handoff',
                        'handoff_message' => 'The office will share the ranks.',
                    ],
                    [
                        'title' => 'Dropper',
                        'action' => 'questions',
                        'questions' => [[
                            'label' => 'Your name',
                            'field_type' => 'short_text',
                            'saves_as' => 'child_name',
                            'is_required' => true,
                        ]],
                    ],
                ],
            ]],
        ], null, true);

        $this->assertSame('success', $result['status'] ?? null);
        $jee = WhatsAppChatButton::query()->where('title', 'JEE')->first();
        $syllabus = WhatsAppChatButton::query()->where('title', 'Syllabus')->first();
        $class = WhatsAppChatButton::query()->where('title', 'Class 11')->first();
        $this->assertNotNull($jee);
        $this->assertSame('menu', $jee->action);
        $this->assertSame(3, WhatsAppChatButton::query()->where('parent_id', $jee->id)->count());
        $this->assertSame($jee->id, $syllabus?->parent_id);
        $this->assertSame($syllabus?->id, $class?->parent_id);

        Http::fake([
            'https://graph.facebook.com/v20.0/1234567890/messages' => Http::response([
                'messages' => [['id' => 'wamid.CHATOUT']],
            ], 200),
        ]);

        $this->postWebhook($this->textPayload('wamid.WORD', '919876508080', 'jee'));
        $this->postWebhook($this->buttonPayload('wamid.JEE', '919876508080', 'chatbtn:'.$jee->id, 'JEE'));
        $this->postWebhook($this->buttonPayload('wamid.SYL', '919876508080', 'chatbtn:'.$syllabus->id, 'Syllabus'));
        $this->postWebhook($this->buttonPayload('wamid.C11', '919876508080', 'chatbtn:'.$class->id, 'Class 11'));

        $sent = Http::recorded();
        $titles = function (int $index) use ($sent): array {
            return collect(data_get($sent[$index][0]->data(), 'interactive.action.buttons'))
                ->pluck('reply.title')
                ->all();
        };

        $this->assertSame(['JEE'], $titles(0));
        $this->assertSame(['Syllabus', 'Last year rank', 'Dropper'], $titles(1));
        $this->assertSame(['Class 11'], $titles(2));
        $this->assertSame('Your name', data_get($sent[3][0]->data(), 'text.body'));
    }

    public function test_a_course_button_sends_the_photo_then_the_pdf_then_the_next_buttons(): void
    {
        $this->configureWhatsApp();
        Storage::disk('local')->put('whatsapp-chat-flow/jee.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));
        Storage::disk('local')->put('whatsapp-chat-flow/jee.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF");

        $result = app(WhatsAppInchatFormService::class)->saveChat([
            'name' => 'Course help',
            'trigger_word' => 'admission',
            'welcome_message' => 'Which course?',
            'thanks_message' => 'Thank you.',
            'fallback_message' => 'Please tap one of the buttons.',
            'buttons' => [[
                'title' => 'IIT-JEE',
                'action' => 'menu',
                'menu_message' => 'Choose a class.',
                'image_path' => 'whatsapp-chat-flow/jee.png',
                'image_name' => 'jee-photo.png',
                'document_path' => 'whatsapp-chat-flow/jee.pdf',
                'document_name' => 'jee-syllabus.pdf',
                'buttons' => [[
                    'title' => 'Class 11',
                    'action' => 'handoff',
                    'handoff_message' => 'The office will reply.',
                ]],
            ]],
        ], null, true);

        $this->assertSame('success', $result['status'] ?? null);
        $course = WhatsAppChatButton::query()->where('title', 'IIT-JEE')->first();
        $this->assertSame('whatsapp-chat-flow/jee.png', $course?->image_path);
        $this->assertSame('jee-syllabus.pdf', $course?->document_name);

        $sentCount = 0;
        Http::fake(function () use (&$sentCount) {
            $sentCount++;

            return Http::response(['id' => 'media-'.$sentCount, 'messages' => [['id' => 'wamid.FILE.'.$sentCount]]], 200);
        });

        $this->postWebhook($this->textPayload('wamid.WORD', '919876509090', 'admission'));
        $this->postWebhook($this->buttonPayload('wamid.TAP', '919876509090', 'chatbtn:'.$course->id, 'IIT-JEE'));

        $messages = collect(Http::recorded())
            ->filter(fn (array $pair) => str_contains($pair[0]->url(), '/messages'))
            ->map(fn (array $pair) => $pair[0]->data())
            ->values();

        $this->assertSame('button', data_get($messages[0], 'interactive.type'));
        $this->assertSame(['IIT-JEE'], collect(data_get($messages[0], 'interactive.action.buttons'))->pluck('reply.title')->all());
        $this->assertSame('image', data_get($messages[1], 'type'));
        $this->assertSame('document', data_get($messages[2], 'type'));
        $this->assertSame('jee-syllabus.pdf', data_get($messages[2], 'document.filename'));
        $this->assertSame(['Class 11'], collect(data_get($messages[3], 'interactive.action.buttons'))->pluck('reply.title')->all());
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
    /**
     * @return array<string, mixed>
     */
    protected function templateButtonPayload(string $wamid, string $from, string $text): array
    {
        return [
            'object' => 'whatsapp_business_account',
            'entry' => [[
                'changes' => [[
                    'value' => [
                        'messages' => [[
                            'from' => $from,
                            'id' => $wamid,
                            'type' => 'button',
                            'button' => [
                                'text' => $text,
                                'payload' => $text,
                            ],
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
