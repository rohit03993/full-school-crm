<?php

namespace Tests\Feature;

use App\Enums\LeadSource;
use App\Enums\StudentStatus;
use App\Models\Enquiry;
use App\Models\LeadSquaredSyncRun;
use App\Models\Setting;
use App\Models\Student;
use App\Services\EnquiryService;
use App\Services\LeadSquaredSyncSettingsService;
use App\Services\LeadTimelineService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LeadSquaredSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Setting::flushValueCache();
    }

    public function test_ping_requires_enabled_sync_and_valid_api_key(): void
    {
        $settings = app(LeadSquaredSyncSettingsService::class);

        $this->getJson(route('api.leadsquared.ping'))
            ->assertForbidden();

        $key = $settings->rotateKey();

        $this->getJson(route('api.leadsquared.ping'), ['X-Api-Key' => 'wrong-key'])
            ->assertUnauthorized();

        $this->getJson(route('api.leadsquared.ping'), ['X-Api-Key' => $key])
            ->assertOk()
            ->assertJsonPath('success', true);

        $settings->setEnabled(false);

        $this->getJson(route('api.leadsquared.ping'), ['X-Api-Key' => $key])
            ->assertForbidden();
    }

    public function test_sync_creates_unassigned_leadsquared_leads_and_skips_duplicates_on_resync(): void
    {
        $key = app(LeadSquaredSyncSettingsService::class)->rotateKey();

        $payload = [
            'source_url' => 'https://siera-in21.leadsquared.com/report/ReportConfig_leads_trend_report',
            'synced_by' => 'Agra Center',
            'leads' => [
                [
                    'prospect_id' => 'lsq-uuid-1001',
                    'student_name' => 'Devrishi',
                    'father_name' => '-',
                    'email' => 'devrishi07042011@gmail.com',
                    'phone' => '+91-8004843633',
                    'contact_stage' => 'Prospect',
                    'contact_score' => '37',
                    'owner' => 'Agra Center',
                    'created_on' => '2026-12-05 11:23:44',
                ],
                [
                    'prospect_id' => 'lsq-uuid-1002',
                    'student_name' => 'Shivani daksh',
                    'father_name' => '',
                    'email' => 'shivanineet51@gmail.com',
                    'phone' => '+91-7668677948',
                    'contact_stage' => 'Under Counselling',
                    'contact_score' => '17',
                    'owner' => 'Agra Center',
                    'created_on' => '2026-12-05 15:30:15',
                ],
            ],
        ];

        $this->postJson(route('api.leadsquared.sync'), $payload, ['X-Api-Key' => $key])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('summary.created', 2)
            ->assertJsonPath('summary.existing_noted', 0)
            ->assertJsonPath('summary.already_synced', 0);

        $enquiry = Enquiry::query()->where('leadsquared_prospect_id', 'lsq-uuid-1001')->first();

        $this->assertNotNull($enquiry);
        $this->assertSame(LeadSource::LeadSquared, $enquiry->lead_source);
        $this->assertNull($enquiry->meeting_with_user_id);
        $this->assertNull($enquiry->calling_assigned_at);
        $this->assertSame('Devrishi', $enquiry->student->name);
        $this->assertNull($enquiry->student->father_name);
        $this->assertSame('devrishi07042011@gmail.com', $enquiry->student->email);
        $this->assertSame('8004843633', $enquiry->student->mobile);
        $this->assertSame('Prospect', $enquiry->leadsquared_meta['contact_stage']);
        $this->assertSame(1, LeadSquaredSyncRun::query()->count());

        // Re-syncing the exact same leads must not duplicate leads or add extra visit notes
        $this->postJson(route('api.leadsquared.sync'), $payload, ['X-Api-Key' => $key])
            ->assertOk()
            ->assertJsonPath('summary.created', 0)
            ->assertJsonPath('summary.already_synced', 2);

        $this->assertSame(2, Enquiry::query()->count());
        $this->assertSame(1, $enquiry->visits()->count());
    }

    public function test_existing_crm_lead_gets_a_single_crm_and_leadsquared_note_without_duplicating(): void
    {
        $existing = app(EnquiryService::class)->create([
            'name' => 'Priyanshu',
            'mobile' => '6396957657',
            'message' => 'Submitted enquiry on website.',
        ], null, LeadSource::Website);

        $key = app(LeadSquaredSyncSettingsService::class)->rotateKey();

        $payload = [
            'leads' => [
                [
                    'prospect_id' => 'lsq-uuid-2001',
                    'student_name' => 'priyanshu',
                    'father_name' => 'Ramesh Kumar',
                    'email' => 'priyanshugarhouli12345@gmail.com',
                    'phone' => '+91-6396957657',
                    'contact_stage' => 'Prospect',
                    'contact_score' => '19',
                    'owner' => 'Agra Center',
                    'created_on' => '2026-12-07 04:10:39',
                    'source_campaign' => 'Meta Dec Campaign',
                ],
            ],
        ];

        $this->postJson(route('api.leadsquared.sync'), $payload, ['X-Api-Key' => $key])
            ->assertOk()
            ->assertJsonPath('summary.created', 0)
            ->assertJsonPath('summary.existing_noted', 1)
            ->assertJsonPath('summary.already_synced', 0);

        $existing->refresh();

        $this->assertSame(1, Enquiry::query()->count());
        $this->assertSame(LeadSource::Website, $existing->lead_source);
        $this->assertSame('lsq-uuid-2001', $existing->leadsquared_prospect_id);
        $this->assertSame('Ramesh Kumar', $existing->student->father_name);
        $this->assertSame('priyanshugarhouli12345@gmail.com', $existing->student->email);

        $noteVisit = $existing->visits()->latest('id')->first();
        $this->assertNotNull($noteVisit);
        $this->assertTrue($noteVisit->isLeadSquaredNote());
        $this->assertStringContainsString('Already in CRM and also on LeadSquared.', (string) $noteVisit->discussion_summary);
        $this->assertStringContainsString('Meta Dec Campaign', (string) $noteVisit->discussion_summary);

        $timeline = app(LeadTimelineService::class)->forStudent($existing->student);
        $this->assertTrue($timeline->contains(fn (array $item): bool => $item['label'] === 'LeadSquared' && $item['detail'] === 'CRM + LeadSquared'));

        // Second sync of the same lead should skip without adding a duplicate note
        $this->postJson(route('api.leadsquared.sync'), $payload, ['X-Api-Key' => $key])
            ->assertOk()
            ->assertJsonPath('summary.existing_noted', 0)
            ->assertJsonPath('summary.already_synced', 1);

        $this->assertSame(2, $existing->visits()->count());
    }

    public function test_enrolled_student_is_noted_without_creating_new_lead_and_invalid_rows_are_skipped(): void
    {
        $student = Student::query()->create([
            'name' => 'Alok Jatav',
            'mobile' => '8707832202',
            'portal_password' => 'secret',
            'status' => StudentStatus::Enrolled,
        ]);

        $key = app(LeadSquaredSyncSettingsService::class)->rotateKey();

        $this->postJson(route('api.leadsquared.sync'), [
            'leads' => [
                [
                    'prospect_id' => 'lsq-uuid-3001',
                    'student_name' => 'Alok Jatav',
                    'phone' => '+91-8707832202',
                    'contact_stage' => 'Prospect',
                ],
                [
                    'prospect_id' => 'lsq-uuid-3002',
                    'student_name' => 'No Phone',
                    'phone' => '12345',
                ],
            ],
        ], ['X-Api-Key' => $key])
            ->assertOk()
            ->assertJsonPath('summary.created', 0)
            ->assertJsonPath('summary.enrolled_noted', 1)
            ->assertJsonPath('summary.invalid', 1);

        $student->refresh();

        $this->assertSame(StudentStatus::Enrolled, $student->status);
        $this->assertSame(0, Enquiry::query()->count());
        $this->assertSame(1, $student->visits()->count());
        $this->assertStringContainsString('Already in CRM (Student) and also on LeadSquared.', (string) $student->visits()->first()->discussion_summary);
    }
}
