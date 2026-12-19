<?php

namespace Tests\Feature;

use App\Filament\Resources\Enquiries\Pages\ListEnquiries;
use App\Support\CrmCacheInvalidator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class PhaseTwoDatabaseResilienceTest extends TestCase
{
    use RefreshDatabase;

    public function test_phase_two_performance_indexes_exist_on_core_tables(): void
    {
        $this->assertTrue(Schema::hasIndex('students', 'students_alternate_mobile_idx'));
        $this->assertTrue(Schema::hasIndex('students', 'students_city_idx'));
        $this->assertTrue(Schema::hasIndex('students', 'students_status_created_idx'));

        $this->assertTrue(Schema::hasIndex('enquiries', 'enquiries_deleted_lsq_mod_idx'));
        $this->assertTrue(Schema::hasIndex('enquiries', 'enquiries_source_deleted_idx'));
        $this->assertTrue(Schema::hasIndex('enquiries', 'enquiries_deleted_assigned_idx'));
        $this->assertTrue(Schema::hasIndex('enquiries', 'enquiries_deleted_visit_status_idx'));

        $this->assertTrue(Schema::hasIndex('meta_whatsapp_messages', 'meta_wa_phone_id_idx'));
        $this->assertTrue(Schema::hasIndex('meta_whatsapp_messages', 'meta_wa_phone_created_idx'));

        $this->assertTrue(Schema::hasIndex('payments', 'payments_date_status_idx'));
        $this->assertTrue(Schema::hasIndex('leadsquared_sync_runs', 'lsq_sync_runs_created_idx'));
    }

    public function test_leads_tab_counts_cache_flushes_via_cache_invalidator(): void
    {
        Cache::put(ListEnquiries::TAB_COUNTS_CACHE_KEY, ['open' => 999], 60);
        $this->assertTrue(Cache::has(ListEnquiries::TAB_COUNTS_CACHE_KEY));

        CrmCacheInvalidator::afterEnquiryChange();
        $this->assertFalse(Cache::has(ListEnquiries::TAB_COUNTS_CACHE_KEY));

        Cache::put(ListEnquiries::TAB_COUNTS_CACHE_KEY, ['open' => 888], 60);
        CrmCacheInvalidator::afterBulkImport();
        $this->assertFalse(Cache::has(ListEnquiries::TAB_COUNTS_CACHE_KEY));
    }

    public function test_crm_cleanup_prunes_only_expired_and_old_housekeeping_rows(): void
    {
        $nowTs = now()->getTimestamp();

        // Expired vs active cache rows
        DB::table('cache')->insert([
            ['key' => 'expired_key', 'value' => 'v', 'expiration' => $nowTs - 600],
            ['key' => 'fresh_key', 'value' => 'v', 'expiration' => $nowTs + 3600],
        ]);

        // Expired vs active sessions
        DB::table('sessions')->insert([
            ['id' => 'expired-sess', 'payload' => 'x', 'last_activity' => $nowTs - 200000],
            ['id' => 'active-sess', 'payload' => 'x', 'last_activity' => $nowTs - 60],
        ]);

        // Old (>90d) vs recent leadsquared_sync_runs
        DB::table('leadsquared_sync_runs')->insert([
            [
                'received_count' => 10,
                'created_at' => now()->subDays(100),
                'updated_at' => now()->subDays(100),
            ],
            [
                'received_count' => 20,
                'created_at' => now()->subDays(5),
                'updated_at' => now()->subDays(5),
            ],
        ]);

        // Old (>30d) vs recent failed_jobs
        DB::table('failed_jobs')->insert([
            [
                'uuid' => (string) Str::uuid(),
                'connection' => 'database',
                'queue' => 'default',
                'payload' => '{}',
                'exception' => 'old error',
                'failed_at' => now()->subDays(45),
            ],
            [
                'uuid' => (string) Str::uuid(),
                'connection' => 'database',
                'queue' => 'default',
                'payload' => '{}',
                'exception' => 'recent error',
                'failed_at' => now()->subDays(2),
            ],
        ]);

        $exitCode = Artisan::call('crm:cleanup');
        $this->assertSame(0, $exitCode);

        $this->assertDatabaseMissing('cache', ['key' => 'expired_key']);
        $this->assertDatabaseHas('cache', ['key' => 'fresh_key']);

        $this->assertDatabaseMissing('sessions', ['id' => 'expired-sess']);
        $this->assertDatabaseHas('sessions', ['id' => 'active-sess']);

        $this->assertSame(1, DB::table('leadsquared_sync_runs')->count());
        $this->assertDatabaseHas('leadsquared_sync_runs', ['received_count' => 20]);

        $this->assertSame(1, DB::table('failed_jobs')->count());
        $this->assertDatabaseHas('failed_jobs', ['exception' => 'recent error']);
    }
}
