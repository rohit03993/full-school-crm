<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use Throwable;

class CrmDeployCommand extends Command
{
    protected $signature = 'crm:deploy
        {--skip-env : Skip automatic production .env hardening}
        {--force-env : Apply .env hardening even when APP_ENV is not production}
        {--dry-run : Preview .env hardening changes without writing or deploying}';

    protected $description = 'One-command safe production deployment: auto-hardens .env (logs, HTTPS cookies, Redis cache if live), runs migrations, rebuilds caches, and verifies crm:health.';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');

        if (! $this->option('skip-env')) {
            $shouldHardenEnv = app()->isProduction() || (bool) $this->option('force-env');

            if ($shouldHardenEnv) {
                $envResult = $this->hardenEnvFile(base_path('.env'), $dryRun);

                if ($envResult['changes'] === []) {
                    $this->info('.env is already hardened (no changes needed).');
                } else {
                    foreach ($envResult['changes'] as $key => $value) {
                        $this->line(($dryRun ? '[dry-run] Would set ' : 'Updated .env: ')."{$key}={$value}");
                    }
                    if (! $dryRun && filled($envResult['backup'])) {
                        $this->info('Saved .env backup to '.basename((string) $envResult['backup']));
                    }
                }
            } else {
                $this->line('Skipping .env hardening in non-production environment (use --force-env to preview/apply).');
            }
        }

        if ($dryRun) {
            $this->info('[dry-run] Skipping migrate, cache rebuild, and health check.');

            return self::SUCCESS;
        }

        // Run Artisan steps in fresh PHP subprocesses so newly updated .env values are cleanly loaded.
        $steps = [
            ['optimize:clear'],
            ['migrate', '--force', '--no-interaction'],
            ['config:cache'],
            ['route:cache'],
            ['view:cache'],
            ['crm:health'],
        ];

        foreach ($steps as $args) {
            $label = 'php artisan '.implode(' ', $args);
            $this->newLine();
            $this->info("==> {$label}");

            $result = Process::path(base_path())
                ->timeout(300)
                ->run(array_merge([PHP_BINARY, base_path('artisan')], $args));

            $output = trim($result->output());
            if ($output !== '') {
                $this->output->writeln($output);
            }

            $errorOutput = trim($result->errorOutput());
            if ($errorOutput !== '') {
                $this->error($errorOutput);
            }

            if (! $result->successful()) {
                $this->error("Step failed: {$label}");

                return self::FAILURE;
            }
        }

        $this->newLine();
        $this->info('Task Book CRM deployment completed cleanly.');

        return self::SUCCESS;
    }

    /**
     * Safely harden a production .env file in-place without overwriting existing custom Redis prefixes
     * or breaking servers that do not have Redis running.
     *
     * @return array{changes: array<string, string>, backup: ?string}
     */
    public function hardenEnvFile(string $envPath, bool $dryRun = false, ?bool $redisAvailableOverride = null): array
    {
        if (! is_file($envPath)) {
            return ['changes' => [], 'backup' => null];
        }

        $original = File::get($envPath);
        $current = $this->parseEnvKeyValues($original);
        $desired = [];

        // 1. Daily rotating logs (14-day retention) so disk never fills from a single laravel.log
        $logStack = strtolower(trim((string) ($current['LOG_STACK'] ?? '')));
        if ($logStack === '' || $logStack === 'single') {
            $desired['LOG_STACK'] = 'daily';
        }
        if (blank($current['LOG_DAILY_DAYS'] ?? null)) {
            $desired['LOG_DAILY_DAYS'] = '14';
        }

        // 2. HTTPS-only & encrypted sessions on HTTPS production sites
        $appUrl = trim((string) ($current['APP_URL'] ?? ''), " \t\n\r\0\x0B\"'");
        if (str_starts_with(strtolower($appUrl), 'https://')) {
            if (strtolower(trim((string) ($current['SESSION_SECURE_COOKIE'] ?? ''))) !== 'true') {
                $desired['SESSION_SECURE_COOKIE'] = 'true';
            }
            if (strtolower(trim((string) ($current['SESSION_ENCRYPT'] ?? ''))) !== 'true') {
                $desired['SESSION_ENCRYPT'] = 'true';
            }
        }

        // 3. Unique per-institute Redis prefix derived from APP_URL host (never overwrites an existing prefix)
        $redisAvailable = $redisAvailableOverride ?? $this->isRedisReachable();

        if ($redisAvailable) {
            if (blank($current['REDIS_PREFIX'] ?? null)) {
                $host = (string) (parse_url($appUrl, PHP_URL_HOST) ?: ($current['APP_NAME'] ?? 'crm'));
                $desired['REDIS_PREFIX'] = Str::slug(str_replace('.', '_', trim($host, "\"'")), '_').'_';
            }

            $cacheStore = strtolower(trim((string) ($current['CACHE_STORE'] ?? '')));
            if ($cacheStore === '' || $cacheStore === 'database' || $cacheStore === 'file') {
                $desired['CACHE_STORE'] = 'redis';
            }
        }

        if ($desired === []) {
            return ['changes' => [], 'backup' => null];
        }

        if ($dryRun) {
            return ['changes' => $desired, 'backup' => null];
        }

        $backupPath = $envPath.'.bak.'.now()->format('Ymd_His');
        File::copy($envPath, $backupPath);

        $updated = $this->applyEnvUpdates($original, $desired);
        File::put($envPath, $updated);

        return ['changes' => $desired, 'backup' => $backupPath];
    }

    protected function isRedisReachable(): bool
    {
        if (! extension_loaded('redis') && ! class_exists(\Predis\Client::class)) {
            return false;
        }

        try {
            $pong = Redis::connection('cache')->ping();

            return $pong === true || strtoupper((string) $pong) === 'PONG' || (string) $pong === '1';
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @return array<string, string>
     */
    protected function parseEnvKeyValues(string $contents): array
    {
        $values = [];

        foreach (preg_split('/\r\n|\r|\n/', $contents) ?: [] as $line) {
            $trimmed = trim($line);

            if ($trimmed === '' || str_starts_with($trimmed, '#') || ! str_contains($trimmed, '=')) {
                continue;
            }

            [$key, $value] = explode('=', $trimmed, 2);
            $key = trim($key);

            if ($key !== '') {
                $values[$key] = trim($value);
            }
        }

        return $values;
    }

    /**
     * @param  array<string, string>  $updates
     */
    protected function applyEnvUpdates(string $contents, array $updates): string
    {
        $eol = str_contains($contents, "\r\n") ? "\r\n" : "\n";
        $lines = preg_split('/\r\n|\r|\n/', $contents) ?: [];
        $applied = [];

        foreach ($lines as $index => $line) {
            foreach ($updates as $key => $value) {
                if (preg_match('/^\s*'.preg_quote($key, '/').'\s*=/', $line) === 1) {
                    $lines[$index] = "{$key}={$value}";
                    $applied[$key] = true;
                }
            }
        }

        foreach ($updates as $key => $value) {
            if (! isset($applied[$key])) {
                $lines[] = "{$key}={$value}";
            }
        }

        return rtrim(implode($eol, $lines), "\r\n").$eol;
    }
}
