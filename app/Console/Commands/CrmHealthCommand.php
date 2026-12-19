<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class CrmHealthCommand extends Command
{
    protected $signature = 'crm:health {--json : Emit machine-readable JSON for uptime monitors or scripts}';

    protected $description = 'Run a read-only production stability & infrastructure health check (DB, Cache/Redis, Queue, Disk, OPcache, Logging, Security).';

    public function handle(): int
    {
        $checks = [];
        $hasFailure = false;
        $hasWarning = false;

        // 1. Database connectivity + latency
        $dbStart = microtime(true);
        try {
            DB::select('SELECT 1');
            $dbMs = round((microtime(true) - $dbStart) * 1000, 2);
            $dbStatus = $dbMs > 250 ? 'warn' : 'ok';
            $checks['database'] = [
                'status' => $dbStatus,
                'detail' => config('database.default')." connected ({$dbMs}ms)",
            ];
            if ($dbStatus === 'warn') {
                $hasWarning = true;
            }
        } catch (Throwable $exception) {
            $hasFailure = true;
            $checks['database'] = [
                'status' => 'fail',
                'detail' => $exception->getMessage(),
            ];
        }

        // 2. Cache read/write check
        $cacheDriver = (string) config('cache.default');
        $probeKey = 'crm:health:probe:'.bin2hex(random_bytes(4));
        try {
            $cacheStart = microtime(true);
            Cache::put($probeKey, 'ok', 30);
            $readBack = Cache::get($probeKey);
            Cache::forget($probeKey);
            $cacheMs = round((microtime(true) - $cacheStart) * 1000, 2);

            if ($readBack !== 'ok') {
                $hasFailure = true;
                $checks['cache'] = ['status' => 'fail', 'detail' => "{$cacheDriver} read-back mismatch"];
            } else {
                $status = ($cacheDriver === 'database' && app()->isProduction()) ? 'warn' : 'ok';
                if ($status === 'warn') {
                    $hasWarning = true;
                }
                $checks['cache'] = [
                    'status' => $status,
                    'detail' => "{$cacheDriver} read/write ok ({$cacheMs}ms)".($status === 'warn' ? ' — switch to redis for lower DB load' : ''),
                ];
            }
        } catch (Throwable $exception) {
            $hasFailure = true;
            $checks['cache'] = ['status' => 'fail', 'detail' => $exception->getMessage()];
        }

        // 3. Queue health (pending, failed, retry_after safety vs 900s campaign timeout)
        $queueDriver = (string) config('queue.default');
        $retryAfter = (int) config("queue.connections.{$queueDriver}.retry_after", 0);
        $pendingJobs = Schema::hasTable('jobs') ? DB::table('jobs')->count() : 0;
        $failedJobs = Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : 0;
        $queueWarnings = [];

        if ($retryAfter > 0 && $retryAfter <= 900) {
            $queueWarnings[] = "retry_after={$retryAfter}s <= 900s job timeout";
        }
        if ($failedJobs > 0) {
            $queueWarnings[] = "{$failedJobs} failed job(s)";
        }
        if ($pendingJobs > 500) {
            $queueWarnings[] = "{$pendingJobs} queued backlog";
        }

        $queueStatus = $queueWarnings === [] ? 'ok' : 'warn';
        if ($queueStatus === 'warn') {
            $hasWarning = true;
        }
        $checks['queue'] = [
            'status' => $queueStatus,
            'detail' => "driver={$queueDriver}, retry_after={$retryAfter}s, pending={$pendingJobs}, failed={$failedJobs}"
                .($queueWarnings !== [] ? ' ('.implode('; ', $queueWarnings).')' : ''),
        ];

        // 4. Storage disk free space
        $storagePath = storage_path();
        $totalBytes = @disk_total_space($storagePath);
        $freeBytes = @disk_free_space($storagePath);
        if (is_numeric($totalBytes) && is_numeric($freeBytes) && $totalBytes > 0) {
            $usedPct = round((1 - ($freeBytes / $totalBytes)) * 100, 1);
            $freeGb = round($freeBytes / (1024 ** 3), 2);
            $diskStatus = $usedPct >= 90 ? 'fail' : ($usedPct >= 80 ? 'warn' : 'ok');
            if ($diskStatus === 'fail') {
                $hasFailure = true;
            } elseif ($diskStatus === 'warn') {
                $hasWarning = true;
            }
            $checks['disk'] = [
                'status' => $diskStatus,
                'detail' => "{$usedPct}% used ({$freeGb} GB free)",
            ];
        } else {
            $checks['disk'] = ['status' => 'warn', 'detail' => 'Unable to read disk free space'];
            $hasWarning = true;
        }

        // 5. Log rotation & debug safety
        $logChannels = config('logging.channels.stack.channels', []);
        $isRotating = config('logging.default') === 'daily'
            || (config('logging.default') === 'stack' && in_array('daily', (array) $logChannels, true));
        $debugOn = (bool) config('app.debug');
        $logDetail = 'channel='.config('logging.default').' ('.implode(',', (array) $logChannels).'), debug='.($debugOn ? 'ON' : 'off');
        $logStatus = ($debugOn && app()->isProduction()) ? 'fail' : (! $isRotating ? 'warn' : 'ok');
        if ($logStatus === 'fail') {
            $hasFailure = true;
        } elseif ($logStatus === 'warn') {
            $hasWarning = true;
        }
        $checks['logging_and_debug'] = [
            'status' => $logStatus,
            'detail' => $logDetail,
        ];

        // 6. Session & cookie hardening (production HTTPS check)
        $sessionSecure = (bool) config('session.secure');
        $sessionEncrypt = (bool) config('session.encrypt');
        $secStatus = (app()->isProduction() && (! $sessionSecure || ! $sessionEncrypt)) ? 'warn' : 'ok';
        if ($secStatus === 'warn') {
            $hasWarning = true;
        }
        $checks['session_security'] = [
            'status' => $secStatus,
            'detail' => 'driver='.config('session.driver').', secure='.($sessionSecure ? 'true' : 'false').', encrypt='.($sessionEncrypt ? 'true' : 'false'),
        ];

        // 7. PHP OPcache (note: CLI may have enable_cli=0 while PHP-FPM has it enabled)
        $opcacheLoaded = extension_loaded('Zend OPcache');
        $checks['php_runtime'] = [
            'status' => 'ok',
            'detail' => 'PHP '.PHP_VERSION.', memory_limit='.ini_get('memory_limit').', opcache_ext='.($opcacheLoaded ? 'loaded' : 'missing'),
        ];

        $overall = $hasFailure ? 'fail' : ($hasWarning ? 'warn' : 'ok');

        if ($this->option('json')) {
            $this->line((string) json_encode([
                'status' => $overall,
                'checked_at' => now()->toIso8601String(),
                'checks' => $checks,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return $hasFailure ? self::FAILURE : self::SUCCESS;
        }

        $rows = [];
        foreach ($checks as $name => $info) {
            $rows[] = [$name, strtoupper($info['status']), $info['detail']];
        }

        $this->table(['Check', 'Status', 'Details'], $rows);
        $this->line('Overall status: '.strtoupper($overall));

        return $hasFailure ? self::FAILURE : self::SUCCESS;
    }
}
