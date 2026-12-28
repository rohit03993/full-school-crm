<?php

namespace App\Console\Commands;

use App\Models\MetaWhatsAppTemplate;
use App\Services\MetaWhatsAppService;
use App\Services\MetaWhatsAppTemplateSubmitService;
use Illuminate\Console\Command;

class SubmitScheduleUtilityTemplateCommand extends Command
{
    protected $signature = 'whatsapp:submit-schedule-template
        {--name=student_schedule_update_v2 : Template name on Meta}
        {--center=Motion Agra Center : Center/institute signature at the bottom}
        {--allow-category-change : Allow Meta to reclassify category if needed}';

    protected $description = 'Submit a clean Utility schedule/status update template (8 slots: student name + 7 manual fields) to Meta for approval.';

    public function handle(MetaWhatsAppTemplateSubmitService $submit, MetaWhatsAppService $meta): int
    {
        if (! $meta->isConfigured()) {
            $this->error('Meta WhatsApp API is not configured on this server.');

            return self::FAILURE;
        }

        $name = trim((string) $this->option('name'));
        $center = trim((string) $this->option('center')) ?: config('app.name', 'Institute');

        if (MetaWhatsAppTemplate::query()->where('name', $name)->exists()) {
            $this->warn("Template '{$name}' already exists in this CRM.");

            return self::SUCCESS;
        }

        $portalUrl = rtrim((string) config('app.url', 'https://taskbook.co.in'), '/').'/portal/login';

        $body = <<<TEXT
Dear {{1}},

Your scheduled examination details for {{2}} ({{3}}) are as follows:

Last Date for Details Verification: {{4}}
Exam Date: {{5}}
Exam Timing: {{6}}
Exam City: {{7}}
Portal Link: {{8}}

Please ensure your student record is verified before the deadline to be eligible for the examination.

Regards,
{$center}
TEXT;

        $template = $submit->submit([
            'name' => $name,
            'language' => 'en',
            'category' => 'UTILITY',
            'allow_category_change' => (bool) $this->option('allow-category-change'),
            'header_format' => 'TEXT',
            'header_text' => 'Exam Schedule Update',
            'body_text' => $body,
            'body_examples' => [
                'Rinku Yadav',
                'CBT Assessment',
                'English Medium',
                '28 Dec 2026',
                '11 Jan 2027',
                '3:00 PM - 6:00 PM',
                'Agra Center',
                $portalUrl,
            ],
            'param_mappings' => [
                'student.name',
                'manual',
                'manual',
                'manual',
                'manual',
                'manual',
                'manual',
                'manual',
            ],
        ]);

        $this->info("Submitted '{$template->name}' (ID {$template->id}, status: {$template->status}, category: {$template->category}).");

        return self::SUCCESS;
    }
}
