<?php

namespace App\Console\Commands;

use App\Services\StorageCleanupService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CrmCleanupCommand extends Command
{
    protected $signature = 'crm:cleanup';

    protected $description = 'Remove stale Livewire uploads and prune expired sessions, cache entries, and old sync/job logs (never touches student, lead, fee, or attendance data).';

    public function handle(StorageCleanupService $cleanup): int
    {
        $results = $cleanup->run();
        $prunedLogins = app(\App\Services\StaffLoginSessionService::class)->pruneOldSessions();
        $prunedDb = $this->pruneHousekeepingTables();

        $this->info("Removed {$results['livewire_temp']} stale temporary upload(s).");
        $this->info("Removed {$results['orphan_files']} orphan stored file(s).");
        $this->info("Removed {$prunedLogins} staff login session(s) older than ".\App\Services\StaffLoginSessionService::RETAIN_DAYS.' days.');
        $this->info("Pruned housekeeping rows: {$prunedDb['cache']} expired cache, {$prunedDb['cache_locks']} expired lock(s), {$prunedDb['sessions']} expired session(s), {$prunedDb['sync_runs']} old sync run(s), {$prunedDb['failed_jobs']} old failed job(s).");

        return self::SUCCESS;
    }

    /**
     * Safely prune strictly operational/housekeeping tables so MySQL disk and indexes never bloat.
     *
     * @return array{cache: int, cache_locks: int, sessions: int, sync_runs: int, failed_jobs: int}
     */
    protected function pruneHousekeepingTables(): array
    {
        $nowTs = now()->getTimestamp();
        $pruned = [
            'cache' => 0,
            'cache_locks' => 0,
            'sessions' => 0,
            'sync_runs' => 0,
            'failed_jobs' => 0,
        ];

        if (Schema::hasTable('cache')) {
            $pruned['cache'] = DB::table('cache')
                ->where('expiration', '<', $nowTs)
                ->delete();
        }

        if (Schema::hasTable('cache_locks')) {
            $pruned['cache_locks'] = DB::table('cache_locks')
                ->where('expiration', '<', $nowTs)
                ->delete();
        }

        if (Schema::hasTable('sessions')) {
            $lifetimeSeconds = max(3600, ((int) config('session.lifetime', 1440)) * 60);
            $pruned['sessions'] = DB::table('sessions')
                ->where('last_activity', '<', $nowTs - $lifetimeSeconds)
                ->delete();
        }

        if (Schema::hasTable('leadsquared_sync_runs')) {
            $pruned['sync_runs'] = DB::table('leadsquared_sync_runs')
                ->where('created_at', '<', now()->subDays(90))
                ->delete();
        }

        if (Schema::hasTable('failed_jobs')) {
            $pruned['failed_jobs'] = DB::table('failed_jobs')
                ->where('failed_at', '<', now()->subDays(30))
                ->delete();
        }

        return $pruned;
    }
}
