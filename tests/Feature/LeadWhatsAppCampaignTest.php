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
}
