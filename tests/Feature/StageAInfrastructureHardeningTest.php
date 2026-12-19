<?php

namespace Tests\Feature;

use App\Jobs\RunWhatsAppCampaignJob;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class StageAInfrastructureHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_queue_retry_after_exceeds_whatsapp_campaign_job_timeout(): void
    {
        $job = new RunWhatsAppCampaignJob(42);

        $this->assertInstanceOf(ShouldBeUnique::class, $job);
        $this->assertSame('whatsapp-campaign:42', $job->uniqueId());
        $this->assertGreaterThan($job->timeout, (int) config('queue.connections.database.retry_after'));
        $this->assertGreaterThan($job->timeout, (int) config('queue.connections.redis.retry_after'));
        $this->assertGreaterThan($job->timeout, $job->uniqueFor);
    }

    public function test_default_stack_log_channel_rotates_daily(): void
    {
        $source = file_get_contents(config_path('logging.php'));

        $this->assertIsString($source);
        $this->assertStringContainsString("env('LOG_STACK', 'daily')", $source);
    }

    public function test_crm_health_command_outputs_clean_table_and_json(): void
    {
        $exitCode = Artisan::call('crm:health', ['--json' => true]);
        $this->assertSame(0, $exitCode);

        $decoded = json_decode(Artisan::output(), true);
        $this->assertIsArray($decoded);
        $this->assertContains($decoded['status'] ?? null, ['ok', 'warn']);
        $this->assertSame('ok', $decoded['checks']['database']['status'] ?? null);
        $this->assertSame('ok', $decoded['checks']['cache']['status'] ?? null);
        $this->assertArrayHasKey('queue', $decoded['checks']);
        $this->assertArrayHasKey('disk', $decoded['checks']);
        $this->assertArrayHasKey('logging_and_debug', $decoded['checks']);
    }

    public function test_dashboard_widget_templates_use_visible_polling(): void
    {
        $analytics = file_get_contents(resource_path('views/filament/widgets/dashboard-analytics.blade.php'));
        $opsStrip = file_get_contents(resource_path('views/filament/widgets/dashboard-ops-strip.blade.php'));

        $this->assertIsString($analytics);
        $this->assertIsString($opsStrip);
        $this->assertStringContainsString('wire:poll.{{ $poll }}.visible', $analytics);
        $this->assertStringContainsString('wire:poll.{{ $poll }}.visible', $opsStrip);
    }
}
