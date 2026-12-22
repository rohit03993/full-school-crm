<?php

namespace Tests\Feature;

use App\Enums\StudentStatus;
use App\Enums\WhatsAppTemplateAudience;
use App\Filament\Resources\MetaWhatsAppTemplates\MetaWhatsAppTemplateResource;
use App\Models\MetaWhatsAppTemplate;
use App\Models\Student;
use App\Models\WhatsAppTemplate;
use App\Services\WhatsAppTemplateCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
