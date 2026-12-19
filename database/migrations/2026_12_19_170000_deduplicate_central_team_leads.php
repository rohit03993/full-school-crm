<?php

use App\Services\CentralTeamLeadDeduplicationService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('enquiries') || ! Schema::hasTable('students')) {
            return;
        }

        // Safely merge any duplicate active Central Team enquiries created by earlier concurrent iframe syncs.
        // Zero enrolled/protected students or manual records are ever deleted.
        app(CentralTeamLeadDeduplicationService::class)->deduplicate();
    }

    public function down(): void
    {
        // No-op: deduplicated rows are soft-deleted and safely recoverable if needed.
    }
};
