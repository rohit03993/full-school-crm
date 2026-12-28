<?php

namespace App\Console\Commands;

use App\Models\MetaWhatsAppTemplate;
use App\Services\MetaWhatsAppService;
use App\Services\MetaWhatsAppTemplateSubmitService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class SubmitScheduleUtilityTemplateCommand extends Command
{
    protected $signature = 'whatsapp:submit-schedule-template
        {--name=student_schedule_image_v1 : Template name on Meta}
        {--image= : Optional path to a sample .jpg or .png image for the IMAGE header}
        {--center=Motion Agra Center : Center/institute signature at the bottom}
        {--allow-category-change : Allow Meta to reclassify category if needed}';

    protected $description = 'Submit a clean Utility IMAGE-header schedule update template (8 slots: student name + 7 manual fields) to Meta for approval.';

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

Last Date: {{4}}
Exam Date: {{5}}
Exam Timing: {{6}}
Exam City: {{7}}
Portal Link: {{8}}

Please ensure your student record is verified before the deadline to be eligible for the examination.

Regards,
{$center}
TEXT;

        $sampleRelative = $this->prepareSampleImage((string) ($this->option('image') ?? ''));

        $template = $submit->submit([
            'name' => $name,
            'language' => 'en',
            'category' => 'UTILITY',
            'allow_category_change' => (bool) $this->option('allow-category-change'),
            'header_format' => 'IMAGE',
            'header_sample' => $sampleRelative,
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

    protected function prepareSampleImage(string $imagePath): string
    {
        $imagePath = trim($imagePath);

        if ($imagePath !== '' && is_file($imagePath)) {
            $ext = strtolower(pathinfo($imagePath, PATHINFO_EXTENSION));
            $ext = in_array($ext, ['jpg', 'jpeg', 'png'], true) ? $ext : 'jpg';
            $relative = 'whatsapp-template-samples/schedule-header.'.$ext;
            Storage::disk('local')->put($relative, (string) file_get_contents($imagePath));

            return $relative;
        }

        $relative = 'whatsapp-template-samples/schedule-header.png';

        if (function_exists('imagecreatetruecolor')) {
            $img = imagecreatetruecolor(800, 418);
            $bg = imagecolorallocate($img, 248, 250, 252);
            $bar = imagecolorallocate($img, 15, 23, 42);
            $accent = imagecolorallocate($img, 245, 158, 11);
            imagefill($img, 0, 0, $bg);
            imagefilledrectangle($img, 0, 0, 800, 96, $bar);
            imagefilledrectangle($img, 0, 96, 800, 104, $accent);
            ob_start();
            imagepng($img);
            $bytes = (string) ob_get_clean();
            imagedestroy($img);
            Storage::disk('local')->put($relative, $bytes);

            return $relative;
        }

        // Minimal 1x1 valid PNG fallback if GD is unavailable.
        $tinyPng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
        Storage::disk('local')->put($relative, $tinyPng ?: '');

        return $relative;
    }
}
