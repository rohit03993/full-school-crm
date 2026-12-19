<?php

namespace Tests\Feature;

use App\Enums\LeadSource;
use App\Enums\RoleName;
use App\Enums\StudentStatus;
use App\Enums\VisitStatus;
use App\Filament\Pages\LeadSquaredSyncPage;
use App\Filament\Resources\Enquiries\Pages\ListEnquiries;
use App\Models\Enquiry;
use App\Models\LeadSquaredSyncRun;
use App\Models\Setting;
use App\Models\Student;
use App\Models\User;
use App\Services\CentralTeamLeadDeduplicationService;
use App\Services\EnquiryService;
use App\Services\LeadSquaredSyncSettingsService;
use App\Services\LeadTimelineService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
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
        $this->assertStringContainsString('Already in CRM and also with Central Team.', (string) $noteVisit->discussion_summary);
        $this->assertStringContainsString('Meta Dec Campaign', (string) $noteVisit->discussion_summary);

        $timeline = app(LeadTimelineService::class)->forStudent($existing->student);
        $this->assertTrue($timeline->contains(fn (array $item): bool => $item['label'] === 'Central Team' && $item['detail'] === 'CRM + Central Team'));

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
        $this->assertStringContainsString('Already in CRM (Student) and also with Central Team.', (string) $student->visits()->first()->discussion_summary);
    }

    public function test_manage_contacts_fields_map_class_tag_stream_utm_and_contact_number(): void
    {
        $key = app(LeadSquaredSyncSettingsService::class)->rotateKey();

        $this->postJson(route('api.leadsquared.sync'), [
            'source_url' => 'https://in21.leadsquared.com/LeadManagement',
            'synced_by' => 'Manage Contacts (Agra Center)',
            'leads' => [
                [
                    'contact_number' => '10045852',
                    'student_name' => 'Sumit yadav',
                    'phone' => '+91-9580049057',
                    'stream' => 'JEE',
                    'current_class' => '11th',
                    'utm_source' => 'facebook',
                    'owner' => 'Agra Center',
                    'created_on' => '12/12/2026 07:45 AM',
                    'modified_on' => '12/12/2026 11:16 AM',
                ],
            ],
        ], ['X-Api-Key' => $key])
            ->assertOk()
            ->assertJsonPath('summary.created', 1);

        $enquiry = Enquiry::query()->where('leadsquared_prospect_id', 'lsq_contact:10045852')->first();

        $this->assertNotNull($enquiry);
        $this->assertSame('Sumit yadav', $enquiry->student->name);
        $this->assertSame('9580049057', $enquiry->student->mobile);
        $this->assertSame('11', $enquiry->classTag?->name);
        $this->assertSame('JEE', $enquiry->leadsquared_meta['stream']);
        $this->assertSame('facebook', $enquiry->leadsquared_meta['utm_source']);
        $this->assertSame('10045852', $enquiry->leadsquared_meta['contact_number']);
        $this->assertStringContainsString('Stream: JEE', (string) $enquiry->visits()->first()->discussion_summary);
        $this->assertStringContainsString('UTM: facebook', (string) $enquiry->visits()->first()->discussion_summary);
    }

    public function test_already_synced_placeholder_lead_is_enriched_in_place_with_contact_details(): void
    {
        $key = app(LeadSquaredSyncSettingsService::class)->rotateKey();

        // First sync had placeholder name and only mobile
        $this->postJson(route('api.leadsquared.sync'), [
            'leads' => [
                [
                    'student_name' => 'LeadSquared Lead',
                    'phone' => '+91-6396957657',
                ],
            ],
        ], ['X-Api-Key' => $key])
            ->assertOk()
            ->assertJsonPath('summary.created', 1);

        // Second sync brings full Contact Details (real name, email, state, class, ZipAI intent & notes)
        $this->postJson(route('api.leadsquared.sync'), [
            'leads' => [
                [
                    'prospect_id' => '511cbf7f-d117-493d-9034-817f90f33a4c',
                    'contact_number' => '9973331',
                    'student_name' => 'priyanshu',
                    'email' => 'priyanshugarhouli123457789@gmail.com',
                    'phone' => '+91-6396957657',
                    'state' => 'uttar_pradesh',
                    'stream' => 'jee',
                    'current_class' => '11',
                    'contact_stage' => 'Prospect',
                    'contact_score' => '19',
                    'contact_origin' => 'Lead Ads',
                    'contact_source' => 'FB Lead Ads',
                    'intent' => 'MODERATE',
                    'intent_score' => '74',
                    'call_quality_score' => '57',
                    'intent_justification' => 'Customer explicitly stated they need to prepare for NIT.',
                    'recent_notes' => ['11th // bio // hindi // bhadau // up //', 'First Call Done: Center enquiry Agra.'],
                ],
            ],
        ], ['X-Api-Key' => $key])
            ->assertOk()
            ->assertJsonPath('summary.created', 0)
            ->assertJsonPath('summary.updated', 1);

        $this->assertSame(1, Enquiry::query()->count());

        $enquiry = Enquiry::query()->with(['student', 'classTag'])->first();
        $this->assertNotNull($enquiry);
        $this->assertSame('511cbf7f-d117-493d-9034-817f90f33a4c', $enquiry->leadsquared_prospect_id);
        $this->assertSame('priyanshu', $enquiry->student->name);
        $this->assertSame('priyanshugarhouli123457789@gmail.com', $enquiry->student->email);
        $this->assertSame('Uttar Pradesh', $enquiry->student->state);
        $this->assertSame('11', $enquiry->classTag?->name);
        $this->assertSame(1, $enquiry->visits()->count());

        $summary = (string) $enquiry->visits()->first()->discussion_summary;
        $this->assertStringContainsString('Stream: JEE', $summary);
        $this->assertStringContainsString('Intent: MODERATE', $summary);
        $this->assertStringContainsString('Intent Score: 74', $summary);
        $this->assertStringContainsString('Customer explicitly stated they need to prepare for NIT.', $summary);
        $this->assertStringContainsString('First Call Done: Center enquiry Agra.', $summary);
    }

    public function test_central_team_tag_latest_modified_ordering_and_extra_columns_capture(): void
    {
        $this->assertSame('Central Team', LeadSource::LeadSquared->label());
        $this->assertSame('leadsquared', LeadSource::LeadSquared->value);

        $key = app(LeadSquaredSyncSettingsService::class)->rotateKey();

        // Row 1 is newer (12:11 PM), Row 2 is older (10:09 AM) — mimics Smart Views top-to-bottom sync
        $this->postJson(route('api.leadsquared.sync'), [
            'source_url' => 'https://in21.leadsquared.com/LeadManagement/SmartViews',
            'synced_by' => 'Central Team (Smart Views · P2 - Pending Calls)',
            'leads' => [
                [
                    'prospect_id' => 'lsq-uuid-priyanka',
                    'student_name' => 'Priyanka Swarnkar',
                    'phone' => '+91-8218951154',
                    'current_class' => '10th',
                    'school_name' => 'DPS Agra',
                    'address' => 'Civil Lines',
                    'pincode' => '282002',
                    'city' => 'Agra',
                    'contact_source' => 'MTSE',
                    'contact_score' => '47',
                    'contact_stage' => 'Prospect',
                    'created_on' => '05/10/2026 08:29 PM',
                    'modified_on' => '19/12/2026 12:11 PM',
                    'page_view' => 'Smart Views · P2 - Pending Calls',
                    'extra_columns' => [
                        'Board' => 'CBSE',
                        'Target Exam' => 'NEET 2028',
                    ],
                ],
                [
                    'prospect_id' => 'lsq-uuid-harsh',
                    'student_name' => 'Harsh',
                    'phone' => '+91-9368922700',
                    'current_class' => '12th',
                    'contact_source' => 'JEE Nurture',
                    'contact_score' => '450',
                    'contact_stage' => 'Prospect',
                    'created_on' => '07/04/2025 12:45 PM',
                    'modified_on' => '19/12/2026 10:09 AM',
                    'page_view' => 'Smart Views · P2 - Pending Calls',
                ],
            ],
        ], ['X-Api-Key' => $key])
            ->assertOk()
            ->assertJsonPath('summary.created', 2);

        $orderedNames = Enquiry::query()
            ->with('student')
            ->orderByRaw('COALESCE(enquiries.leadsquared_modified_at, enquiries.created_at) desc')
            ->orderByDesc('enquiries.id')
            ->get()
            ->map(fn (Enquiry $e): string => (string) $e->student?->name)
            ->all();

        // Priyanka (12:11 PM) MUST appear strictly before Harsh (10:09 AM)
        $this->assertSame(['Priyanka Swarnkar', 'Harsh'], $orderedNames);

        $priyanka = Enquiry::query()->where('leadsquared_prospect_id', 'lsq-uuid-priyanka')->firstOrFail();
        $this->assertSame('2026-12-19 12:11:00', $priyanka->leadsquared_modified_at?->format('Y-m-d H:i:s'));
        $this->assertSame('2026-10-05 20:29:00', $priyanka->leadsquared_created_at?->format('Y-m-d H:i:s'));
        $this->assertSame('Agra', $priyanka->student->city);
        $this->assertSame('Civil Lines', $priyanka->student->address);
        $this->assertSame('282002', $priyanka->student->pincode);
        $this->assertSame('DPS Agra', $priyanka->schoolTag?->name);
        $this->assertSame('CBSE', $priyanka->leadsquared_meta['extra_columns']['Board']);
        $this->assertSame('NEET 2028', $priyanka->leadsquared_meta['extra_columns']['Target Exam']);
        $this->assertStringContainsString('Board: CBSE', (string) $priyanka->visits()->first()->discussion_summary);
        $this->assertStringContainsString('Modified: 19/12/2026 12:11 PM', (string) $priyanka->visits()->first()->discussion_summary);

        // Re-syncing Harsh with a newer Modified On (02:30 PM) from Manage Contacts enriches extra_columns & moves Harsh to top
        $this->postJson(route('api.leadsquared.sync'), [
            'source_url' => 'https://in21.leadsquared.com/LeadManagement',
            'synced_by' => 'Central Team (Manage Contacts)',
            'leads' => [
                [
                    'prospect_id' => 'lsq-uuid-harsh',
                    'student_name' => 'Harsh',
                    'phone' => '+91-9368922700',
                    'stream' => 'JEE',
                    'utm_source' => 'google',
                    'modified_on' => '19/12/2026 02:30 PM',
                    'extra_columns' => [
                        'Medium' => 'English',
                    ],
                ],
            ],
        ], ['X-Api-Key' => $key])
            ->assertOk()
            ->assertJsonPath('summary.updated', 1);

        $reorderedNames = Enquiry::query()
            ->with('student')
            ->orderByRaw('COALESCE(enquiries.leadsquared_modified_at, enquiries.created_at) desc')
            ->orderByDesc('enquiries.id')
            ->get()
            ->map(fn (Enquiry $e): string => (string) $e->student?->name)
            ->all();

        $this->assertSame(['Harsh', 'Priyanka Swarnkar'], $reorderedNames);
    }

    public function test_all_leads_table_shows_central_team_tag_latest_modified_first_and_easy_filters(): void
    {
        Role::query()->firstOrCreate(['name' => RoleName::SuperAdmin->value, 'guard_name' => 'web']);
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole(RoleName::SuperAdmin->value);

        $key = app(LeadSquaredSyncSettingsService::class)->rotateKey();

        $this->postJson(route('api.leadsquared.sync'), [
            'leads' => [
                [
                    'prospect_id' => 'lsq-ui-1',
                    'student_name' => 'Priyanka Swarnkar',
                    'phone' => '+91-8218951154',
                    'stream' => 'NEET',
                    'current_class' => '10th',
                    'city' => 'Agra',
                    'contact_source' => 'MTSE',
                    'created_on' => '05/10/2026 08:29 PM',
                    'modified_on' => '19/12/2026 12:11 PM',
                ],
                [
                    'prospect_id' => 'lsq-ui-2',
                    'student_name' => 'Harsh',
                    'phone' => '+91-9368922700',
                    'stream' => 'JEE',
                    'current_class' => '12th',
                    'city' => 'Mathura',
                    'utm_source' => 'google',
                    'created_on' => '07/04/2025 12:45 PM',
                    'modified_on' => '19/12/2026 10:09 AM',
                ],
            ],
        ], ['X-Api-Key' => $key])->assertOk();

        $priyanka = Enquiry::query()->where('leadsquared_prospect_id', 'lsq-ui-1')->firstOrFail();
        $harsh = Enquiry::query()->where('leadsquared_prospect_id', 'lsq-ui-2')->firstOrFail();

        Livewire::actingAs($admin)
            ->test(ListEnquiries::class)
            ->assertOk()
            ->assertSee('Central Team')
            ->assertSee('05 Oct 2026, 08:29 PM')
            ->assertCanSeeTableRecords([$priyanka, $harsh], inOrder: true)
            ->filterTable('central_team_stream', 'JEE')
            ->assertCanSeeTableRecords([$harsh])
            ->assertCanNotSeeTableRecords([$priyanka])
            ->resetTableFilters()
            ->filterTable('city', 'Agra')
            ->assertCanSeeTableRecords([$priyanka])
            ->assertCanNotSeeTableRecords([$harsh])
            ->resetTableFilters()
            ->filterTable('central_team_sub_source', 'MTSE')
            ->assertCanSeeTableRecords([$priyanka])
            ->assertCanNotSeeTableRecords([$harsh]);
    }

    public function test_same_mobile_in_batch_and_existing_duplicates_merge_cleanly_to_one_lead(): void
    {
        $key = app(LeadSquaredSyncSettingsService::class)->rotateKey();

        // Same mobile appears twice in one batch with complementary columns -> must create only ONE lead
        $this->postJson(route('api.leadsquared.sync'), [
            'leads' => [
                [
                    'prospect_id' => 'lsq-dup-1',
                    'student_name' => 'Priyanka Swarnkar',
                    'phone' => '+91-8218951154',
                    'current_class' => '10th',
                    'city' => 'Agra',
                    'contact_source' => 'MTSE',
                    'modified_on' => '19/12/2026 12:11 PM',
                ],
                [
                    'prospect_id' => 'lsq-dup-1',
                    'student_name' => 'Priyanka Swarnkar',
                    'phone' => '8218951154',
                    'stream' => 'NEET',
                    'utm_source' => 'google',
                    'modified_on' => '19/12/2026 12:11 PM',
                ],
            ],
        ], ['X-Api-Key' => $key])
            ->assertOk()
            ->assertJsonPath('summary.created', 1);

        $this->assertSame(1, Enquiry::query()->count());
        $kept = Enquiry::query()->with('student')->firstOrFail();
        $this->assertSame('Agra', $kept->student->city);
        $this->assertSame('NEET', $kept->leadsquared_meta['stream']);
        $this->assertSame('MTSE', $kept->leadsquared_meta['contact_source']);

        // Simulate a pre-existing race-condition duplicate pair in DB (like before the fix)
        $dupStudent = Student::query()->create([
            'name' => 'Priyanka Swarnkar',
            'mobile' => '8218951154',
            'email' => 'priyanka@example.com',
            'portal_password' => 'secret',
            'status' => StudentStatus::Enquiry,
        ]);

        Enquiry::query()->create([
            'student_id' => $dupStudent->id,
            'enquiry_number' => 'MOT-ENQ-2026-999999',
            'course_id' => $kept->course_id,
            'lead_source' => LeadSource::LeadSquared,
            'leadsquared_prospect_id' => 'lsq-dup-1',
            'leadsquared_meta' => [
                'contact_score' => '47',
                'extra_columns' => ['Board' => 'CBSE'],
            ],
            'leadsquared_modified_at' => '2026-12-19 14:00:00',
        ]);

        $dedup = app(CentralTeamLeadDeduplicationService::class);
        $this->assertSame(1, $dedup->countDuplicateEnquiries());

        $result = $dedup->deduplicate();
        $this->assertSame(1, $result['groups_merged']);
        $this->assertSame(1, $result['duplicates_removed']);
        $this->assertSame(1, $result['students_cleaned']);

        $this->assertSame(1, Enquiry::query()->activeLeads()->count());
        $this->assertSame(0, $dedup->countDuplicateEnquiries());

        $kept->refresh();
        $this->assertSame('priyanka@example.com', $kept->student->email);
        $this->assertSame('47', $kept->leadsquared_meta['contact_score']);
        $this->assertSame('CBSE', $kept->leadsquared_meta['extra_columns']['Board']);
        $this->assertSame('2026-12-19 14:00:00', $kept->leadsquared_modified_at?->format('Y-m-d H:i:s'));
    }

    public function test_already_students_and_duplicates_tabs_work_without_polluting_all_leads(): void
    {
        Role::query()->firstOrCreate(['name' => RoleName::SuperAdmin->value, 'guard_name' => 'web']);
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole(RoleName::SuperAdmin->value);

        // 0. Normal bulk-imported enrolled student who NEVER appeared in any lead/sync (MUST NOT show in Already Students or Duplicates!)
        $normalStudent = Student::query()->create([
            'name' => 'Normal Bulk Student',
            'mobile' => '9111122222',
            'portal_password' => 'secret',
            'status' => StudentStatus::Enrolled,
        ]);
        Enquiry::query()->create([
            'student_id' => $normalStudent->id,
            'enquiry_number' => 'SYS-BULK-001',
            'course_id' => \App\Support\DefaultCourse::undecided()->id,
            'lead_source' => LeadSource::BulkImport,
            'latest_visit_status' => VisitStatus::Joined,
        ]);

        // 1. Enrolled student with NO enquiry (e.g. bulk imported) who DOES match Central Team sync
        $enrolledStudent = Student::query()->create([
            'name' => 'Aditya Verma',
            'mobile' => '9219186817',
            'city' => 'Agra',
            'portal_password' => 'secret',
            'status' => StudentStatus::Enrolled,
        ]);

        // 1b. Dropped student who ALSO matches Central Team sync
        $droppedStudent = Student::query()->create([
            'name' => 'Rohit Dropped',
            'mobile' => '9219186899',
            'city' => 'Agra',
            'portal_password' => 'secret',
            'status' => StudentStatus::Dropped,
        ]);

        // 2. Existing Website lead
        app(EnquiryService::class)->create([
            'name' => 'Riya Sharma',
            'mobile' => '9876501234',
            'message' => 'Website enquiry',
        ], null, LeadSource::Website);

        $key = app(LeadSquaredSyncSettingsService::class)->rotateKey();

        // Sync enrolled student + existing website lead + duplicate mobile in same batch
        $this->postJson(route('api.leadsquared.sync'), [
            'leads' => [
                [
                    'prospect_id' => 'lsq-enrolled-1',
                    'student_name' => 'Aditya Verma',
                    'phone' => '+91-9219186817',
                    'contact_source' => 'MTSE',
                    'modified_on' => '19/12/2026 03:00 PM',
                ],
                [
                    'prospect_id' => 'lsq-dropped-1',
                    'student_name' => 'Rohit Dropped',
                    'phone' => '+91-9219186899',
                    'contact_source' => 'MTSE',
                ],
                [
                    'prospect_id' => 'lsq-invalid-1',
                    'student_name' => 'Missing Phone Lead',
                    'phone' => '12345',
                ],
                [
                    'prospect_id' => 'lsq-overlap-1',
                    'student_name' => 'Riya Sharma',
                    'phone' => '+91-9876501234',
                    'utm_source' => 'google',
                    'modified_on' => '19/12/2026 02:00 PM',
                ],
                [
                    'prospect_id' => 'lsq-dup-a',
                    'student_name' => 'Karan Lodhi',
                    'phone' => '+91-7983481685',
                    'contact_source' => 'Most-Enquiry-Form',
                ],
                [
                    'prospect_id' => 'lsq-dup-b',
                    'student_name' => 'Karan Lodhi',
                    'phone' => '7983481685',
                    'stream' => 'JEE',
                ],
            ],
        ], ['X-Api-Key' => $key])
            ->assertOk()
            ->assertJsonPath('summary.created', 1)
            ->assertJsonPath('summary.existing_noted', 1)
            ->assertJsonPath('summary.enrolled_noted', 2)
            ->assertJsonPath('summary.invalid', 1);

        // All Leads tab shows full total (2 open leads + 2 matched already students = 4 Total Leads)
        Livewire::actingAs($admin)
            ->test(ListEnquiries::class)
            ->assertOk()
            ->assertSee('Total Leads: 4');

        // Already Students tab shows Aditya Verma (Enrolled) AND Rohit Dropped (Dropped), excludes Normal Bulk Student
        Livewire::actingAs($admin)
            ->test(ListEnquiries::class)
            ->set('activeTab', 'already_students')
            ->assertOk()
            ->assertSee('Aditya Verma')
            ->assertSee('Rohit Dropped')
            ->assertSee('Dropped Student')
            ->assertDontSee('Normal Bulk Student')
            ->assertSee('Already Enrolled')
            ->assertSee('STU-'.$enrolledStudent->id)
            ->assertSee('STU-'.$droppedStudent->id)
            ->assertActionHidden('assignFilteredForCalling')
            ->assertActionHidden('deleteTheseLeads');

        // Central Team sync page shows the Skipped / Invalid Phone contact clearly
        Livewire::actingAs($admin)
            ->test(LeadSquaredSyncPage::class)
            ->assertOk()
            ->assertSee('Skipped Contacts (Missing / Invalid Phone)')
            ->assertSee('Missing Phone Lead');

        // Duplicates / Repeat tab shows BOTH Riya Sharma (CRM + Central Team) and Karan Lodhi (2x Duplicate Mobile), never Normal Bulk Student
        Livewire::actingAs($admin)
            ->test(ListEnquiries::class)
            ->set('activeTab', 'duplicates')
            ->assertOk()
            ->assertSee('Riya Sharma')
            ->assertDontSee('Normal Bulk Student')
            ->assertSee('CRM + Central Team')
            ->assertSee('Karan Lodhi')
            ->assertSee('2x Duplicate Mobile')
            ->assertActionHidden('assignFilteredForCalling')
            ->assertActionHidden('deleteTheseLeads');
    }
}
