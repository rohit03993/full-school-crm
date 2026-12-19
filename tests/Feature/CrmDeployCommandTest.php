<?php

namespace Tests\Feature;

use App\Console\Commands\CrmDeployCommand;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class CrmDeployCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_harden_env_upgrades_https_site_with_redis_and_creates_backup(): void
    {
        $tmpDir = storage_path('framework/testing/deploy-env-'.uniqid());
        File::ensureDirectoryExists($tmpDir);
        $envPath = $tmpDir.'/.env';

        File::put($envPath, implode("\n", [
            'APP_NAME="Task Book CRM"',
            'APP_ENV=production',
            'APP_URL=https://client2.taskbook.co.in',
            'LOG_STACK=single',
            'CACHE_STORE=database',
            'SESSION_DRIVER=file',
            'SESSION_ENCRYPT=false',
        ])."\n");

        try {
            $command = new CrmDeployCommand;
            $result = $command->hardenEnvFile($envPath, dryRun: false, redisAvailableOverride: true);

            $this->assertSame([
                'LOG_STACK' => 'daily',
                'LOG_DAILY_DAYS' => '14',
                'SESSION_SECURE_COOKIE' => 'true',
                'SESSION_ENCRYPT' => 'true',
                'REDIS_PREFIX' => 'client2_taskbook_co_in_',
                'CACHE_STORE' => 'redis',
            ], $result['changes']);

            $this->assertNotNull($result['backup']);
            $this->assertFileExists((string) $result['backup']);

            $updated = File::get($envPath);
            $this->assertStringContainsString('LOG_STACK=daily', $updated);
            $this->assertStringContainsString('LOG_DAILY_DAYS=14', $updated);
            $this->assertStringContainsString('SESSION_SECURE_COOKIE=true', $updated);
            $this->assertStringContainsString('SESSION_ENCRYPT=true', $updated);
            $this->assertStringContainsString('REDIS_PREFIX=client2_taskbook_co_in_', $updated);
            $this->assertStringContainsString('CACHE_STORE=redis', $updated);

            // Second run must be 100% idempotent (zero changes)
            $second = $command->hardenEnvFile($envPath, dryRun: false, redisAvailableOverride: true);
            $this->assertSame([], $second['changes']);
            $this->assertNull($second['backup']);
        } finally {
            File::deleteDirectory($tmpDir);
        }
    }

    public function test_harden_env_preserves_custom_redis_prefix_and_skips_redis_when_unavailable(): void
    {
        $tmpDir = storage_path('framework/testing/deploy-env-'.uniqid());
        File::ensureDirectoryExists($tmpDir);
        $envPath = $tmpDir.'/.env';

        File::put($envPath, implode("\n", [
            'APP_ENV=production',
            'APP_URL=https://institute3.example.in',
            'LOG_STACK=single',
            'CACHE_STORE=database',
            'REDIS_PREFIX=custom_inst3_',
            'SESSION_ENCRYPT=false',
        ])."\n");

        try {
            $command = new CrmDeployCommand;
            $result = $command->hardenEnvFile($envPath, dryRun: false, redisAvailableOverride: false);

            // Redis is unavailable on this host -> CACHE_STORE stays database (never breaks site)
            $this->assertArrayNotHasKey('CACHE_STORE', $result['changes']);
            $this->assertArrayNotHasKey('REDIS_PREFIX', $result['changes']);
            $this->assertSame('daily', $result['changes']['LOG_STACK']);
            $this->assertSame('true', $result['changes']['SESSION_SECURE_COOKIE']);
            $this->assertSame('true', $result['changes']['SESSION_ENCRYPT']);

            $updated = File::get($envPath);
            $this->assertStringContainsString('CACHE_STORE=database', $updated);
            $this->assertStringContainsString('REDIS_PREFIX=custom_inst3_', $updated);
        } finally {
            File::deleteDirectory($tmpDir);
        }
    }

    public function test_dry_run_does_not_modify_env_file(): void
    {
        $tmpDir = storage_path('framework/testing/deploy-env-'.uniqid());
        File::ensureDirectoryExists($tmpDir);
        $envPath = $tmpDir.'/.env';
        $original = "APP_URL=https://dry.taskbook.co.in\nLOG_STACK=single\n";
        File::put($envPath, $original);

        try {
            $command = new CrmDeployCommand;
            $result = $command->hardenEnvFile($envPath, dryRun: true, redisAvailableOverride: true);

            $this->assertNotEmpty($result['changes']);
            $this->assertNull($result['backup']);
            $this->assertSame($original, File::get($envPath));
        } finally {
            File::deleteDirectory($tmpDir);
        }
    }

    public function test_config_defaults_derive_unique_redis_prefix_and_https_cookie_flag(): void
    {
        $sessionSrc = file_get_contents(config_path('session.php'));
        $databaseSrc = file_get_contents(config_path('database.php'));

        $this->assertIsString($sessionSrc);
        $this->assertIsString($databaseSrc);
        $this->assertStringContainsString("str_starts_with(strtolower((string) env('APP_URL', '')), 'https://')", $sessionSrc);
        $this->assertStringContainsString("parse_url((string) env('APP_URL', ''), PHP_URL_HOST)", $databaseSrc);
    }
}
