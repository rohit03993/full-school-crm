<?php

namespace Tests\Feature;

use App\Enums\LicenseFeature;
use App\Enums\LicensePlan;
use App\Enums\RoleName;
use App\Enums\StudentStatus;
use App\Filament\Pages\AskCrmPage;
use App\Models\Setting;
use App\Models\Student;
use App\Models\User;
use App\Services\LicenseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TaskBookAiPortalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::query()->whereIn('key', [
            LicenseService::PAYLOAD_KEY,
            LicenseService::SIGNATURE_KEY,
        ])->delete();
        Setting::flushValueCache();

        app(LicenseService::class)->save([
            'plan' => LicensePlan::Custom->value,
            'features' => array_map(
                fn (LicenseFeature $feature): string => $feature->value,
                LicenseFeature::cases(),
            ),
            'expires_at' => now()->addYear()->toDateString(),
        ]);

        Setting::setValue('site.name', 'Test Institute', 'general');
        Setting::setValue('crm.onboarding_completed', '1', 'crm');
    }

    public function test_parent_taskbook_ai_returns_registered_child_only_and_never_leaks_other_students(): void
    {
        config(['ask_crm.use_ai' => false]);

        $aarav = Student::query()->create([
            'name' => 'Aarav Sharma',
            'mobile' => '9876543210',
            'status' => StudentStatus::Enrolled,
        ]);

        $ananya = Student::query()->create([
            'name' => 'Ananya Sharma',
            'mobile' => '9876543210',
            'status' => StudentStatus::Enrolled,
        ]);

        $other = Student::query()->create([
            'name' => 'Rohan Verma',
            'mobile' => '9111111111',
            'status' => StudentStatus::Enrolled,
        ]);

        $this->withSession(['student_portal_id' => $aarav->id])
            ->postJson(route('portal.taskbook-ai.ask'), [
                'question' => 'Tell me about Ananya',
            ])
            ->assertOk()
            ->assertJsonPath('student_id', $ananya->id)
            ->assertJsonPath('student_name', 'Ananya Sharma');

        $response = $this->withSession(['student_portal_id' => $aarav->id])
            ->postJson(route('portal.taskbook-ai.ask'), [
                'question' => 'Tell me about Rohan Verma',
            ])
            ->assertOk();

        $this->assertNotSame($other->id, $response->json('student_id'));
        $this->assertStringNotContainsString('Rohan Verma', (string) $response->json('reply'));
    }

    public function test_staff_can_access_taskbook_ai_page(): void
    {
        Role::findOrCreate(RoleName::SuperAdmin->value);
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole(RoleName::SuperAdmin->value);

        $this->actingAs($admin);

        $this->assertTrue(AskCrmPage::canAccess());
        $this->assertSame('TaskBook AI', AskCrmPage::getNavigationLabel());
        $this->assertSame(
            'aarav bindal',
            strtolower((string) app(\App\Services\AskCrmService::class)->extractStudentName('can you tell me about aarav bindal attendance')),
        );
    }

    public function test_gemini_tool_calling_and_usage_logging_work_end_to_end(): void
    {
        config([
            'ask_crm.use_ai' => true,
            'ask_crm.gemini_api_key' => 'test-key-123',
            'ask_crm.gemini_model' => 'gemini-2.0-flash',
        ]);

        Role::findOrCreate(RoleName::SuperAdmin->value);
        $admin = User::factory()->create(['is_active' => true, 'name' => 'Admin Tester']);
        $admin->assignRole(RoleName::SuperAdmin->value);

        \Illuminate\Support\Facades\Http::fake([
            'https://generativelanguage.googleapis.com/*' => \Illuminate\Support\Facades\Http::sequence()
                ->push([
                    'candidates' => [[
                        'content' => [
                            'parts' => [[
                                'functionCall' => [
                                    'name' => 'fee_report',
                                    'args' => ['date_from' => now()->toDateString(), 'date_to' => now()->toDateString()],
                                ],
                            ]],
                        ],
                    ]],
                    'usageMetadata' => [
                        'promptTokenCount' => 400,
                        'candidatesTokenCount' => 30,
                        'totalTokenCount' => 430,
                    ],
                ], 200)
                ->push([
                    'candidates' => [[
                        'content' => [
                            'parts' => [[
                                'text' => 'Today’s fee collection is **₹0.00** across 0 receipts.',
                            ]],
                        ],
                    ]],
                    'usageMetadata' => [
                        'promptTokenCount' => 520,
                        'candidatesTokenCount' => 25,
                        'totalTokenCount' => 545,
                    ],
                ], 200),
        ]);

        $reply = app(\App\Services\AskCrmService::class)->ask($admin, 'How much fee was collected today?');

        $this->assertStringContainsString('₹0.00', $reply['reply']);
        $this->assertSame(2, \App\Models\AiUsageLog::query()->count());
        $this->assertSame(975, (int) \App\Models\AiUsageLog::query()->sum('total_tokens'));

        $runner = app(\App\Services\TaskBookAiToolRunner::class);
        $this->assertArrayHasKey('classes', $runner->execute($admin, 'attendance_report', ['date' => now()->toDateString()]));
        $this->assertArrayHasKey('assignments', $runner->execute($admin, 'homework_report', ['date' => now()->toDateString()]));

        Student::query()->create([
            'name' => 'Aarav Bindal',
            'mobile' => '9876501234',
            'status' => StudentStatus::Enrolled,
        ]);

        Student::query()->create([
            'name' => 'Aarav Bindal Omprakash Bindal',
            'mobile' => '9876509999',
            'status' => StudentStatus::Enquiry,
        ]);

        $byName = $runner->execute($admin, 'lookup_student', ['query' => 'Aarav Bindal']);
        $this->assertTrue($byName['found']);
        $this->assertSame('Aarav Bindal', $byName['snapshot']['student']['name']);

        $byMobile = $runner->execute($admin, 'lookup_student', ['query' => '9876501234']);
        $this->assertTrue($byMobile['found']);
        $this->assertSame('Aarav Bindal', $byMobile['snapshot']['student']['name']);

        $this->assertArrayHasKey('exams', $runner->execute($admin, 'exam_report', []));
        $this->assertArrayHasKey('cases', $runner->execute($admin, 'cases_report', []));
    }

    public function test_super_admin_can_open_taskbook_ai_usage_settings_page(): void
    {
        Role::findOrCreate(RoleName::SuperAdmin->value);
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole(RoleName::SuperAdmin->value);

        $this->actingAs($admin);

        \Livewire\Livewire::test(\App\Filament\Pages\TaskBookAiSettingsPage::class)
            ->assertOk()
            ->assertSee('Gemini AI Engine')
            ->assertSee('Recent AI Usage Log');
    }
}
