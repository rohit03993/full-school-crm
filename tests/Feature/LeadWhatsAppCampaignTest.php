<?php

namespace Tests\Feature;

use App\Enums\LeadSource;
use App\Enums\LeadTagKind;
use App\Enums\RoleName;
use App\Enums\StaffJobRole;
use App\Enums\StudentStatus;
use App\Enums\VisitStatus;
use App\Enums\WhatsAppAudienceType;
use App\Enums\WhatsAppCampaignStatus;
use App\Filament\Pages\LeadWhatsAppCampaignsPage;
use App\Filament\Resources\Enquiries\EnquiryResource;
use App\Filament\Resources\WhatsAppCampaigns\WhatsAppCampaignResource;
use App\Models\Enquiry;
use App\Models\LeadTag;
use App\Models\Student;
use App\Models\User;
use App\Models\WhatsAppCampaign;
use App\Models\WhatsAppTemplate;
use App\Services\CrmPermissionSyncService;
use App\Services\LeadAssignmentService;
use App\Services\WhatsAppCampaignService;
use App\Support\DefaultCourse;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LeadWhatsAppCampaignTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app(CrmPermissionSyncService::class)->sync();
    }

    public function test_lead_campaign_can_filter_by_school_class_selected_leads_and_numbers(): void
    {
        $admin = $this->createSuperAdmin();
        $template = $this->createTemplate();
        $army = $this->createTag(LeadTagKind::School, 'Army School');
        $city = $this->createTag(LeadTagKind::School, 'City School');
        $class8 = $this->createTag(LeadTagKind::ClassName, '8');
        $class11 = $this->createTag(LeadTagKind::ClassName, '11');

        $armyEight = $this->createLead('Army Eight', '9876501001', $army->id, $class8->id);
        $armyEleven = $this->createLead('Army Eleven', '9876501002', $army->id, $class11->id);
        $cityEight = $this->createLead('City Eight', '9876501003', $city->id, $class8->id);
        $closed = $this->createLead('Closed Lead', '9876501004', $army->id, $class8->id);
        $closed->update(['latest_visit_status' => VisitStatus::NotInterested]);
        $blocked = $this->createLead('Blocked Lead', '9876501005', $army->id, $class8->id);
        $blocked->student->update(['is_call_blocked' => true]);

        $service = app(WhatsAppCampaignService::class);

        $this->assertSame(3, $service->estimateAudienceCount([
            'audience_type' => WhatsAppAudienceType::Leads->value,
        ]));

        $this->assertSame(2, $service->estimateAudienceCount([
            'audience_type' => WhatsAppAudienceType::Leads->value,
            'lead_school_tag_id' => $army->id,
        ]));

        $this->assertSame(2, $service->estimateAudienceCount([
            'audience_type' => WhatsAppAudienceType::Leads->value,
            'lead_class' => '8',
        ]));

        $campaign = $service->createCampaign([
            'name' => 'Army class 8',
            'whatsapp_template_id' => $template->id,
            'audience_type' => WhatsAppAudienceType::Leads->value,
            'lead_school_tag_id' => $army->id,
            'lead_class' => '8',
            'enquiry_ids' => [$armyEight->id, $cityEight->id],
            'lead_mobiles' => "9876501001\n9876501003",
        ], $admin);

        $recipientIds = $campaign->recipients()->pluck('student_id')->all();

        $this->assertSame(WhatsAppAudienceType::Leads, $campaign->audience_type);
        $this->assertSame('leads', $campaign->campaignVariable('audience_source'));
        $this->assertSame(1, $campaign->total_recipients);
        $this->assertContains($armyEight->student_id, $recipientIds);
        $this->assertNotContains($armyEleven->student_id, $recipientIds);
        $this->assertNotContains($cityEight->student_id, $recipientIds);
        $this->assertNotContains($closed->student_id, $recipientIds);
        $this->assertNotContains($blocked->student_id, $recipientIds);
    }

    public function test_counsellor_lead_campaign_only_includes_assigned_leads(): void
    {
        $admin = $this->createSuperAdmin();
        $counsellor = $this->createRoleStaff('Lead Caller', [StaffJobRole::Counsellor->value]);
        $other = $this->createRoleStaff('Other Caller', [StaffJobRole::Counsellor->value]);
        $template = $this->createTemplate();

        $own = $this->createLead('Own Lead', '9876502001');
        $theirs = $this->createLead('Other Lead', '9876502002');

        app(LeadAssignmentService::class)->assignForCalling($own, $counsellor, $admin, notify: false);
        app(LeadAssignmentService::class)->assignForCalling($theirs, $other, $admin, notify: false);

        $campaign = app(WhatsAppCampaignService::class)->createCampaign([
            'name' => 'Assigned only',
            'whatsapp_template_id' => $template->id,
            'audience_type' => WhatsAppAudienceType::Leads->value,
            'assigned_staff_id' => $counsellor->id,
        ], $counsellor);

        $this->assertSame(1, $campaign->total_recipients);
        $this->assertSame($own->student_id, $campaign->recipients()->value('student_id'));
        $this->assertSame($counsellor->id, (int) $campaign->campaignVariable('_assigned_staff_id'));
    }

    public function test_only_super_admin_and_admission_officer_can_open_lead_campaigns(): void
    {
        $admin = $this->createSuperAdmin();
        $counsellor = $this->createRoleStaff('Lead Caller', [StaffJobRole::Counsellor->value]);
        $admission = $this->createRoleStaff('Admission Desk', [StaffJobRole::AdmissionOfficer->value]);
        $campaignStaff = $this->createRoleStaff('Bulk Sender', [StaffJobRole::WhatsappBulkCampaigns->value]);
        $accountant = $this->createRoleStaff('Fee Desk', [StaffJobRole::Accountant->value]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->actingAs($admin);
        $this->assertTrue(LeadWhatsAppCampaignsPage::canAccess());

        $this->actingAs($counsellor);
        $this->assertFalse(LeadWhatsAppCampaignsPage::canAccess());

        $this->actingAs($admission);
        $this->assertTrue(LeadWhatsAppCampaignsPage::canAccess());
        $this->assertTrue(LeadWhatsAppCampaignsPage::userCanSendAllLeads());

        $this->actingAs($campaignStaff);
        $this->assertFalse(LeadWhatsAppCampaignsPage::canAccess());
        $this->assertTrue(WhatsAppCampaignResource::canAccess());

        $this->actingAs($accountant);
        $this->assertFalse(LeadWhatsAppCampaignsPage::canAccess());
    }

    public function test_whatsapp_campaign_list_hides_lead_campaigns(): void
    {
        $admin = $this->createSuperAdmin();
        $template = $this->createTemplate();
        $this->createLead('Open Lead', '9876503001');

        $leadCampaign = app(WhatsAppCampaignService::class)->createCampaign([
            'name' => 'Lead send',
            'whatsapp_template_id' => $template->id,
            'audience_type' => WhatsAppAudienceType::Leads->value,
        ], $admin);

        $studentCampaign = WhatsAppCampaign::query()->create([
            'whatsapp_template_id' => $template->id,
            'audience_type' => WhatsAppAudienceType::Batch,
            'name' => 'Class send',
            'status' => WhatsAppCampaignStatus::Draft,
            'created_by' => $admin->id,
        ]);

        $this->actingAs($admin);

        $ids = WhatsAppCampaignResource::getEloquentQuery()->pluck('id')->all();

        $this->assertContains($studentCampaign->id, $ids);
        $this->assertNotContains($leadCampaign->id, $ids);
        $this->assertFalse(WhatsAppCampaignResource::canView($leadCampaign));
    }

    public function test_school_and_class_lists_hide_unused_old_excel_names(): void
    {
        $usedSchool = $this->createTag(LeadTagKind::School, 'Army School');
        $unusedSchool = $this->createTag(LeadTagKind::School, 'Old Excel School');
        $usedClass = $this->createTag(LeadTagKind::ClassName, '8');
        $this->createTag(LeadTagKind::ClassName, '12');
        $this->createLead('Army Eight', '9876504001', $usedSchool->id, $usedClass->id);

        $schools = EnquiryResource::schoolFilterOptions();
        $classes = EnquiryResource::classFilterOptions();

        $this->assertSame('Army School', $schools[$usedSchool->id] ?? null);
        $this->assertArrayNotHasKey($unusedSchool->id, $schools);
        $this->assertSame('Class 8', $classes['8'] ?? null);
        $this->assertArrayNotHasKey('12', $classes);
    }

    public function test_lead_campaign_class_list_follows_the_chosen_school_and_shows_counts(): void
    {
        $admin = $this->createSuperAdmin();
        $army = $this->createTag(LeadTagKind::School, 'Army School');
        $city = $this->createTag(LeadTagKind::School, 'City School');
        $class8 = $this->createTag(LeadTagKind::ClassName, '8');
        $class11 = $this->createTag(LeadTagKind::ClassName, '11');
        $this->createLead('Army Eight', '9876505001', $army->id, $class8->id);
        $this->createLead('City Eleven', '9876505002', $city->id, $class11->id);

        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $test = Livewire::test(LeadWhatsAppCampaignsPage::class);
        $schoolOptions = implode(' | ', $test->instance()->getSchema('form')->getFlatFields(withHidden: true)['lead_school_tag_id']->getOptions());
        $classOptions = implode(' | ', $test->instance()->getSchema('form')->getFlatFields(withHidden: true)['lead_class']->getOptions());

        $this->assertStringContainsString('Army School (1 lead)', $schoolOptions);
        $this->assertStringContainsString('Class 8 (1 lead)', $classOptions);
        $this->assertStringContainsString('Class 11 (1 lead)', $classOptions);

        $test->set('data.lead_school_tag_id', $army->id);
        $filteredClassOptions = implode(' | ', $test->instance()->getSchema('form')->getFlatFields(withHidden: true)['lead_class']->getOptions());

        $this->assertStringContainsString('Class 8 (1 lead)', $filteredClassOptions);
        $this->assertStringNotContainsString('Class 11 (1 lead)', $filteredClassOptions);
    }

    public function test_lead_campaigns_page_loads_for_super_admin(): void
    {
        $admin = $this->createSuperAdmin();
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(LeadWhatsAppCampaignsPage::class)
            ->assertSuccessful()
            ->assertSee('Lead campaigns')
            ->assertSee('All matching leads');
    }

    public function test_empty_numbers_or_selected_scope_never_falls_back_to_all_leads_and_marketing_filters_work(): void
    {
        $admin = $this->createSuperAdmin();
        $admission = $this->createRoleStaff('Masked Admission', [StaffJobRole::AdmissionOfficer->value]);
        \App\Support\CrmAccess::setStudentMobileVisibility($admission, false);

        $webAgra = $this->createLead('Web Agra Lead', '9876506001');
        $webAgra->update(['lead_source' => LeadSource::Website, 'latest_visit_status' => VisitStatus::Interested]);
        $webAgra->student->update(['city' => 'Agra']);

        $ctDelhi = $this->createLead('CT Delhi Lead', '9876506002');
        $ctDelhi->update([
            'lead_source' => LeadSource::LeadSquared,
            'latest_visit_status' => VisitStatus::NotCalled,
            'leadsquared_meta' => ['stream' => 'JEE'],
        ]);
        $ctDelhi->student->update(['city' => 'Delhi']);

        $service = app(WhatsAppCampaignService::class);

        // Empty numbers or selected scope MUST estimate 0 (never all open leads)
        $this->assertSame(0, $service->estimateAudienceCount([
            'audience_type' => WhatsAppAudienceType::Leads->value,
            'lead_scope' => 'numbers',
            'lead_mobiles' => '12345',
        ]));
        $this->assertSame(0, $service->estimateAudienceCount([
            'audience_type' => WhatsAppAudienceType::Leads->value,
            'lead_scope' => 'selected',
            'enquiry_ids' => [],
        ]));

        // Marketing filters: source, stream, city, visit_status
        $this->assertSame(1, $service->estimateAudienceCount([
            'audience_type' => WhatsAppAudienceType::Leads->value,
            'lead_source' => LeadSource::Website->value,
            'lead_city' => 'Agra',
            'lead_visit_status' => VisitStatus::Interested->value,
        ]));
        $this->assertSame(1, $service->estimateAudienceCount([
            'audience_type' => WhatsAppAudienceType::Leads->value,
            'lead_source' => LeadSource::LeadSquared->value,
            'lead_stream' => 'JEE',
            'lead_city' => 'Delhi',
        ]));

        // Selected leads dropdown hides mobile numbers when Admission Officer has mobile visibility OFF
        $this->actingAs($admission);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $test = Livewire::test(LeadWhatsAppCampaignsPage::class)
            ->set('data.lead_scope', 'selected');
        $selectedLeadOptions = implode(' | ', $test->instance()->getSchema('form')->getFlatFields(withHidden: true)['enquiry_ids']->getOptions());

        $this->assertStringContainsString('Web Agra Lead', $selectedLeadOptions);
        $this->assertStringNotContainsString('9876506001', $selectedLeadOptions);
    }

    public function test_lead_campaign_view_page_can_pause_and_shows_failed_error_reason(): void
    {
        $admin = $this->createSuperAdmin();
        $template = $this->createTemplate();
        $lead = $this->createLead('Failed Lead', '9876507001');

        $campaign = app(WhatsAppCampaignService::class)->createCampaign([
            'name' => 'Pause Test Campaign',
            'whatsapp_template_id' => $template->id,
            'audience_type' => WhatsAppAudienceType::Leads->value,
        ], $admin);

        $campaign->update(['status' => WhatsAppCampaignStatus::Running]);
        $campaign->recipients()->where('student_id', $lead->student_id)->update([
            'status' => \App\Enums\WhatsAppRecipientStatus::Failed,
            'error_message' => 'Meta rejected template parameter',
        ]);

        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(\App\Filament\Pages\LeadWhatsAppCampaignViewPage::class, ['campaign' => $campaign])
            ->assertOk()
            ->assertSee('Meta rejected template parameter')
            ->callAction('pauseSending');

        $this->assertSame(WhatsAppCampaignStatus::Paused, $campaign->fresh()->status);
    }

    protected function createSuperAdmin(): User
    {
        Role::query()->firstOrCreate(['name' => RoleName::SuperAdmin->value, 'guard_name' => 'web']);
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole(RoleName::SuperAdmin->value);

        return $admin;
    }

    /**
     * @param  list<string>  $roles
     */
    protected function createRoleStaff(string $name, array $roles): User
    {
        $user = User::factory()->create(['is_active' => true, 'name' => $name]);
        $user->syncRoles($roles);

        return $user->fresh();
    }

    protected function createTemplate(): WhatsAppTemplate
    {
        return WhatsAppTemplate::query()->create([
            'name' => 'Lead notice',
            'param_count' => 1,
            'param_mappings' => ['student.name'],
        ]);
    }

    protected function createTag(LeadTagKind $kind, string $name): LeadTag
    {
        return LeadTag::query()->create([
            'kind' => $kind->value,
            'name' => $name,
            'name_key' => mb_strtolower($name),
        ]);
    }

    public function test_lead_campaigns_page_shows_estimated_cost_when_template_selected(): void
    {
        $admin = $this->createSuperAdmin();
        $template = $this->createTemplate();
        $this->createLead('Cost Lead', '9876508001');

        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(LeadWhatsAppCampaignsPage::class)
            ->set('data.whatsapp_template_id', $template->id)
            ->assertSee('Est. cost:')
            ->assertSee('/msg');
    }

    public function test_lead_campaign_supports_selecting_multiple_schools_and_multiple_classes(): void
    {
        $army = $this->createTag(LeadTagKind::School, 'Army School');
        $city = $this->createTag(LeadTagKind::School, 'City School');
        $dps = $this->createTag(LeadTagKind::School, 'DPS');
        $c4 = $this->createTag(LeadTagKind::ClassName, '4');
        $c5 = $this->createTag(LeadTagKind::ClassName, '5');
        $c6 = $this->createTag(LeadTagKind::ClassName, '6');

        $this->createLead('Lead A4', '9876509001', $army->id, $c4->id);
        $this->createLead('Lead C5', '9876509002', $city->id, $c5->id);
        $this->createLead('Lead D6', '9876509003', $dps->id, $c6->id);

        $service = app(WhatsAppCampaignService::class);

        $this->assertSame(2, $service->estimateAudienceCount([
            'audience_type' => WhatsAppAudienceType::Leads->value,
            'lead_school_tag_id' => [$army->id, $city->id],
        ]));

        $this->assertSame(2, $service->estimateAudienceCount([
            'audience_type' => WhatsAppAudienceType::Leads->value,
            'lead_class' => ['4', '6'],
        ]));

        $this->assertSame(1, $service->estimateAudienceCount([
            'audience_type' => WhatsAppAudienceType::Leads->value,
            'lead_school_tag_id' => [$army->id, $city->id],
            'lead_class' => ['4'],
        ]));

        // End-to-end createCampaign() with array school & class filters (no Array to string conversion)
        $admin = $this->createSuperAdmin();
        $template = $this->createTemplate();
        $campaign = $service->createCampaign([
            'name' => 'Multi Class 4 and 6',
            'whatsapp_template_id' => $template->id,
            'audience_type' => WhatsAppAudienceType::Leads->value,
            'lead_scope' => 'all',
            'lead_school_tag_id' => [$army->id, $dps->id],
            'lead_class' => ['4', '6'],
        ], $admin);

        $this->assertSame(2, (int) $campaign->total_recipients);
        $service->refreshCampaignRecipients($campaign);
        $this->assertSame(2, (int) $campaign->fresh()->total_recipients);
    }

    protected function createLead(
        string $name,
        string $mobile,
        ?int $schoolTagId = null,
        ?int $classTagId = null,
    ): Enquiry {
        $student = Student::query()->create([
            'name' => $name,
            'mobile' => $mobile,
            'status' => StudentStatus::Enquiry,
        ]);

        return Enquiry::query()->create([
            'student_id' => $student->id,
            'enquiry_number' => 'ENQ-LC-'.$mobile,
            'course_id' => DefaultCourse::undecided()->id,
            'lead_source' => LeadSource::BulkImport,
            'lead_school_tag_id' => $schoolTagId,
            'lead_class_tag_id' => $classTagId,
        ])->fresh(['student']);
    }

    public function test_excel_source_filter_and_active_lead_sources_with_counts_work(): void
    {
        $admin = $this->createSuperAdmin();
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $excelLead = $this->createLead('Exam Excel Lead', '9876508001');
        $excelLead->update([
            'lead_source' => LeadSource::SchoolList,
            'excel_source_name' => 'One Nation One Exam Data',
        ]);

        $webLead = $this->createLead('Web Lead', '9876508002');
        $webLead->update([
            'lead_source' => LeadSource::Website,
            'excel_source_name' => null,
        ]);

        $service = app(WhatsAppCampaignService::class);
        $this->assertSame(1, $service->estimateAudienceCount([
            'audience_type' => WhatsAppAudienceType::Leads->value,
            'lead_excel_source' => ['One Nation One Exam Data'],
        ]));

        $page = Livewire::test(LeadWhatsAppCampaignsPage::class);
        $flatFields = $page->instance()->getSchema('form')->getFlatFields(withHidden: true);

        $sourceOptions = $flatFields['lead_source']->getOptions();
        $this->assertArrayHasKey(LeadSource::SchoolList->value, $sourceOptions);
        $this->assertArrayHasKey(LeadSource::Website->value, $sourceOptions);
        $this->assertArrayNotHasKey(LeadSource::Instagram->value, $sourceOptions);

        $excelOptions = $flatFields['lead_excel_source']->getOptions();
        $this->assertSame([
            'One Nation One Exam Data' => 'One Nation One Exam Data (1)',
        ], $excelOptions);
    }

    public function test_paused_campaign_can_be_deleted_with_its_crm_messages_while_keeping_inbound_replies(): void
    {
        $admin = $this->createSuperAdmin();
        $this->actingAs($admin);

        $lead = $this->createLead('Paused Lead', '9876509001');
        $template = WhatsAppTemplate::query()->create([
            'name' => 'paused_delete_test',
            'param_count' => 1,
            'body' => 'Hello {{1}}',
            'is_active' => true,
        ]);

        $campaign = WhatsAppCampaign::query()->create([
            'whatsapp_template_id' => $template->id,
            'audience_type' => WhatsAppAudienceType::Leads->value,
            'name' => 'Paused Campaign To Delete',
            'status' => \App\Enums\WhatsAppCampaignStatus::Paused,
            'total_recipients' => 1,
            'sent_count' => 1,
            'created_by' => $admin->id,
        ]);

        $recipient = \App\Models\WhatsAppCampaignRecipient::query()->create([
            'whatsapp_campaign_id' => $campaign->id,
            'student_id' => $lead->student_id,
            'phone' => '919876509001',
            'status' => \App\Enums\WhatsAppRecipientStatus::Sent,
        ]);

        $campaignMessage = \App\Models\MetaWhatsAppMessage::query()->create([
            'wamid' => 'wamid.PAUSED.OUT.1',
            'direction' => 'outbound',
            'phone' => '919876509001',
            'student_id' => $lead->student_id,
            'whatsapp_campaign_recipient_id' => $recipient->id,
            'body_preview' => 'Wrong campaign message',
            'message_type' => 'template',
            'status' => 'sent',
            'status_at' => now(),
        ]);

        $inboundReply = \App\Models\MetaWhatsAppMessage::query()->create([
            'wamid' => 'wamid.PAUSED.IN.1',
            'direction' => 'inbound',
            'phone' => '919876509001',
            'student_id' => $lead->student_id,
            'body_preview' => 'Lead reply stays safe',
            'message_type' => 'text',
            'status' => 'received',
            'status_at' => now(),
        ]);

        Livewire::test(\App\Filament\Pages\LeadWhatsAppCampaignViewPage::class, ['campaign' => $campaign])
            ->callAction('deletePaused')
            ->assertRedirect(LeadWhatsAppCampaignsPage::getUrl());

        $this->assertDatabaseMissing('whatsapp_campaigns', ['id' => $campaign->id]);
        $this->assertDatabaseMissing('whatsapp_campaign_recipients', ['id' => $recipient->id]);
        $this->assertDatabaseMissing('meta_whatsapp_messages', ['id' => $campaignMessage->id]);
        $this->assertDatabaseHas('meta_whatsapp_messages', ['id' => $inboundReply->id]);
    }
}
