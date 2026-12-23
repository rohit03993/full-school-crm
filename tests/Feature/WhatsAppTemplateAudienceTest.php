<?php

namespace Tests\Feature;

use App\Enums\RoleName;
use App\Enums\StaffJobRole;
use App\Enums\StudentStatus;
use App\Enums\WhatsAppTemplateAudience;
use App\Filament\Resources\MetaWhatsAppTemplates\MetaWhatsAppTemplateResource;
use App\Models\MetaWhatsAppTemplate;
use App\Models\Student;
use App\Models\User;
use App\Models\WhatsAppTemplate;
use App\Services\WhatsAppTemplateCatalog;
use App\Support\CrmAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class WhatsAppTemplateAudienceTest extends TestCase
{
    use RefreshDatabase;

    private function createApprovedTemplate(string $name, WhatsAppTemplateAudience $audience): WhatsAppTemplate
    {
        MetaWhatsAppTemplate::query()->create([
            'name' => $name,
            'language' => 'en',
            'status' => 'APPROVED',
            'param_count' => 0,
            'body' => 'Body for '.$name,
            'is_active' => true,
            'crm_audience' => $audience->value,
        ]);

        return WhatsAppTemplate::query()->create([
            'name' => $name,
            'param_count' => 0,
            'body' => 'Body for '.$name,
            'is_active' => true,
            'crm_audience' => $audience->value,
        ]);
    }

    public function test_catalog_filters_templates_by_marketing_academics_and_both(): void
    {
        $marketing = $this->createApprovedTemplate('lead_scholarship_offer', WhatsAppTemplateAudience::Marketing);
        $academics = $this->createApprovedTemplate('fee_reminder_due', WhatsAppTemplateAudience::Academics);
        $both = $this->createApprovedTemplate('diwali_wishes', WhatsAppTemplateAudience::Both);

        $catalog = app(WhatsAppTemplateCatalog::class);

        $marketingIds = $catalog->selectableTemplates(WhatsAppTemplateAudience::Marketing)->pluck('id')->all();
        $this->assertContains($marketing->id, $marketingIds);
        $this->assertContains($both->id, $marketingIds);
        $this->assertNotContains($academics->id, $marketingIds);

        $academicsIds = $catalog->selectableTemplates(WhatsAppTemplateAudience::Academics)->pluck('id')->all();
        $this->assertContains($academics->id, $academicsIds);
        $this->assertContains($both->id, $academicsIds);
        $this->assertNotContains($marketing->id, $academicsIds);

        $this->assertNull($catalog->findSelectableTemplate($academics->id, WhatsAppTemplateAudience::Marketing));
        $this->assertNull($catalog->findSelectableTemplate($marketing->id, WhatsAppTemplateAudience::Academics));
        $this->assertNotNull($catalog->findSelectableTemplate($both->id, WhatsAppTemplateAudience::Marketing));
        $this->assertNotNull($catalog->findSelectableTemplate($both->id, WhatsAppTemplateAudience::Academics));
    }

    public function test_audience_for_student_uses_lead_vs_enrolled_status(): void
    {
        $lead = Student::query()->create([
            'name' => 'Lead Student',
            'mobile' => '9876543210',
            'status' => StudentStatus::Enquiry,
        ]);

        $enrolled = Student::query()->create([
            'name' => 'Enrolled Student',
            'mobile' => '9876543211',
            'status' => StudentStatus::Enrolled,
        ]);

        $this->assertSame(WhatsAppTemplateAudience::Marketing, WhatsAppTemplateAudience::forStudent($lead));
        $this->assertSame(WhatsAppTemplateAudience::Academics, WhatsAppTemplateAudience::forStudent($enrolled));
    }

    public function test_mirror_mappings_copies_crm_audience_to_whatsapp_template(): void
    {
        $meta = MetaWhatsAppTemplate::query()->create([
            'name' => 'custom_admission_invite',
            'language' => 'en',
            'status' => 'APPROVED',
            'param_count' => 0,
            'body' => 'Welcome to campus',
            'is_active' => true,
            'crm_audience' => WhatsAppTemplateAudience::Marketing->value,
        ]);

        MetaWhatsAppTemplateResource::mirrorMappingsToWhatsAppTemplate($meta);

        $mirrored = WhatsAppTemplate::query()->where('name', 'custom_admission_invite')->first();
        $this->assertNotNull($mirrored);
        $this->assertSame(WhatsAppTemplateAudience::Marketing, $mirrored->crm_audience);
    }

    public function test_meta_template_resource_scopes_by_staff_job_roles(): void
    {
        $marketing = $this->createApprovedTemplate('mkt_only_tpl', WhatsAppTemplateAudience::Marketing);
        $academics = $this->createApprovedTemplate('acad_only_tpl', WhatsAppTemplateAudience::Academics);
        $both = $this->createApprovedTemplate('both_tpl', WhatsAppTemplateAudience::Both);

        foreach ([RoleName::SuperAdmin->value, StaffJobRole::AdmissionOfficer->value, StaffJobRole::AcademicCoordinator->value] as $roleName) {
            Role::findOrCreate($roleName, 'web');
        }

        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole(RoleName::SuperAdmin->value);

        $marketingStaff = User::factory()->create(['is_active' => true]);
        $marketingStaff->assignRole(StaffJobRole::AdmissionOfficer->value);

        $academicStaff = User::factory()->create(['is_active' => true]);
        $academicStaff->assignRole(StaffJobRole::AcademicCoordinator->value);

        $bothStaff = User::factory()->create(['is_active' => true]);
        $bothStaff->assignRole([StaffJobRole::AdmissionOfficer->value, StaffJobRole::AcademicCoordinator->value]);

        $this->assertSame(WhatsAppTemplateAudience::Both, CrmAccess::whatsAppTemplateAudienceFor($admin));
        $this->assertSame(WhatsAppTemplateAudience::Marketing, CrmAccess::whatsAppTemplateAudienceFor($marketingStaff));
        $this->assertSame(WhatsAppTemplateAudience::Academics, CrmAccess::whatsAppTemplateAudienceFor($academicStaff));
        $this->assertSame(WhatsAppTemplateAudience::Both, CrmAccess::whatsAppTemplateAudienceFor($bothStaff));

        $this->actingAs($marketingStaff);
        $mktNames = MetaWhatsAppTemplateResource::getEloquentQuery()->pluck('name')->all();
        $this->assertContains($marketing->name, $mktNames);
        $this->assertContains($both->name, $mktNames);
        $this->assertNotContains($academics->name, $mktNames);

        $this->actingAs($academicStaff);
        $acadNames = MetaWhatsAppTemplateResource::getEloquentQuery()->pluck('name')->all();
        $this->assertContains($academics->name, $acadNames);
        $this->assertContains($both->name, $acadNames);
        $this->assertNotContains($marketing->name, $acadNames);

        $this->actingAs($bothStaff);
        $bothNames = MetaWhatsAppTemplateResource::getEloquentQuery()->pluck('name')->all();
        $this->assertContains($marketing->name, $bothNames);
        $this->assertContains($academics->name, $bothNames);
        $this->assertContains($both->name, $bothNames);
    }

    public function test_friendly_crm_label_and_quick_pick_mirror_and_display_in_catalog(): void
    {
        $meta = MetaWhatsAppTemplate::query()->create([
            'name' => 'jee_mains_last_date_2026',
            'language' => 'en',
            'status' => 'APPROVED',
            'param_count' => 1,
            'body' => 'Hello {{1}}',
            'is_active' => true,
            'crm_audience' => WhatsAppTemplateAudience::Marketing->value,
            'crm_label' => 'JEE Main 2027 Last Date',
            'is_quick_pick' => true,
        ]);

        MetaWhatsAppTemplateResource::mirrorMappingsToWhatsAppTemplate($meta);

        $mirrored = WhatsAppTemplate::query()->where('name', 'jee_mains_last_date_2026')->first();
        $this->assertNotNull($mirrored);
        $this->assertSame('JEE Main 2027 Last Date', $mirrored->crm_label);
        $this->assertTrue($mirrored->is_quick_pick);
        $this->assertSame('JEE Main 2027 Last Date', $mirrored->displayLabel());

        $options = app(WhatsAppTemplateCatalog::class)->selectableTemplateOptions(WhatsAppTemplateAudience::Marketing);
        $this->assertSame('JEE Main 2027 Last Date (1 param)', $options[$mirrored->id] ?? null);
    }

    public function test_create_meta_whatsapp_template_page_submits_without_null_record_type_error(): void
    {
        Role::findOrCreate(RoleName::SuperAdmin->value, 'web');
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole(RoleName::SuperAdmin->value);

        $mockSubmit = \Mockery::mock(\App\Services\MetaWhatsAppTemplateSubmitService::class);
        $mockSubmit->shouldReceive('submit')
            ->once()
            ->andReturnUsing(function (array $data): MetaWhatsAppTemplate {
                return MetaWhatsAppTemplate::query()->create([
                    'name' => (string) ($data['name'] ?? 'vigyan_veer_test'),
                    'language' => (string) ($data['language'] ?? 'en'),
                    'status' => 'PENDING',
                    'param_count' => 1,
                    'body' => (string) ($data['body_text'] ?? 'Hello {{1}}'),
                    'is_active' => false,
                    'crm_audience' => (string) ($data['crm_audience'] ?? 'both'),
                    'crm_label' => $data['crm_label'] ?? null,
                    'is_quick_pick' => (bool) ($data['is_quick_pick'] ?? false),
                ]);
            });
        $this->app->instance(\App\Services\MetaWhatsAppTemplateSubmitService::class, $mockSubmit);

        $this->actingAs($admin);
        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('admin'));

        \Livewire\Livewire::test(\App\Filament\Resources\MetaWhatsAppTemplates\Pages\CreateMetaWhatsAppTemplate::class)
            ->fillForm([
                'name' => 'vigyan_veer_test',
                'language' => 'en',
                'category' => 'UTILITY',
                'crm_audience' => WhatsAppTemplateAudience::Marketing->value,
                'crm_label' => 'Vigyan Veer Invite',
                'is_quick_pick' => true,
                'header_format' => 'NONE',
                'body_text' => 'Hello {{1}}, welcome!',
                'body_variable_samples' => [
                    ['index' => 1, 'label' => 'Student', 'source' => 'student.name', 'example' => 'Amit'],
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('meta_whatsapp_templates', [
            'name' => 'vigyan_veer_test',
            'crm_audience' => 'marketing',
            'crm_label' => 'Vigyan Veer Invite',
            'is_quick_pick' => 1,
        ]);
    }
}
