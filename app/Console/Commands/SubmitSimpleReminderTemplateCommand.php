<?php

namespace App\Console\Commands;

use App\Models\MetaWhatsAppTemplate;
use App\Services\MetaWhatsAppService;
use App\Services\MetaWhatsAppTemplateSubmitService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class SubmitSimpleReminderTemplateCommand extends Command
{
    protected $signature = 'whatsapp:submit-simple-reminder-template
        {--name=exam_registration_reminder_v1 : Template name on Meta}
        {--image= : Optional path to a sample .jpg or .png image to submit with an IMAGE header}
        {--center=Motion Agra Center : Center/institute signature at the bottom}
        {--allow-category-change : Allow Meta to reclassify category if needed}';

    protected $description = 'Submit a simple 4-variable Utility exam registration reminder template to Meta for approval.';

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

This is a reminder regarding {{2}}. The last date for registration is {{3}}.

If you have not registered for the exam yet, please complete it on the portal:
{{4}}

If you have already registered, please ignore this message.

Regards,
{$center}
TEXT;

        $payload = [
            'name' => $name,
            'language' => 'en',
            'category' => 'UTILITY',
            'allow_category_change' => (bool) $this->option('allow-category-change'),
            'header_format' => 'NONE',
            'body_text' => $body,
            'body_examples' => [
                'Rinku Yadav',
                'CBT Assessment',
                '28 Dec 2026',
                $portalUrl,
            ],
            'param_mappings' => [
                'student.name',
                'manual',
                'manual',
                'manual',
            ],
        ];

        $imagePath = trim((string) ($this->option('image') ?? ''));

        if ($imagePath !== '' && is_file($imagePath)) {
            $ext = strtolower(pathinfo($imagePath, PATHINFO_EXTENSION));
            $ext = in_array($ext, ['jpg', 'jpeg', 'png'], true) ? $ext : 'jpg';
            $relative = 'whatsapp-template-samples/simple-reminder-header.'.$ext;
            Storage::disk('local')->put($relative, (string) file_get_contents($imagePath));
            $payload['header_format'] = 'IMAGE';
            $payload['header_sample'] = $relative;
        }

        $template = $submit->submit($payload);

        $this->info("Submitted '{$template->name}' (ID {$template->id}, status: {$template->status}, category: {$template->category}).");

        return self::SUCCESS;
    }
}
