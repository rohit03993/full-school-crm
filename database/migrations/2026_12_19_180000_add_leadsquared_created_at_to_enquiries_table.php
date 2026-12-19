<?php

use App\Services\LeadSquaredSyncService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('enquiries', function (Blueprint $table): void {
            if (! Schema::hasColumn('enquiries', 'leadsquared_created_at')) {
                $table->timestamp('leadsquared_created_at')
                    ->nullable()
                    ->after('leadsquared_modified_at')
                    ->index();
            }
        });

        // Backfill existing synced leads from leadsquared_meta->created_on (safe, non-destructive)
        if (Schema::hasColumn('enquiries', 'leadsquared_created_at') && Schema::hasColumn('enquiries', 'leadsquared_meta')) {
            $sync = app(LeadSquaredSyncService::class);

            DB::table('enquiries')
                ->whereNotNull('leadsquared_meta')
                ->whereNull('leadsquared_created_at')
                ->orderBy('id')
                ->chunkById(200, function ($rows) use ($sync): void {
                    foreach ($rows as $row) {
                        $meta = is_string($row->leadsquared_meta)
                            ? json_decode($row->leadsquared_meta, true)
                            : null;

                        if (! is_array($meta)) {
                            continue;
                        }

                        $parsed = $sync->parseLeadSquaredDateTime(
                            is_string($meta['created_on'] ?? null) ? $meta['created_on'] : null
                        );

                        if ($parsed !== null) {
                            DB::table('enquiries')
                                ->where('id', $row->id)
                                ->update(['leadsquared_created_at' => $parsed->format('Y-m-d H:i:s')]);
                        }
                    }
                });
        }
    }

    public function down(): void
    {
        Schema::table('enquiries', function (Blueprint $table): void {
            if (Schema::hasColumn('enquiries', 'leadsquared_created_at')) {
                $table->dropColumn('leadsquared_created_at');
            }
        });
    }
};
