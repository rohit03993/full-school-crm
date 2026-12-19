<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->addIndexIfMissing('students', ['alternate_mobile'], 'students_alternate_mobile_idx');
        $this->addIndexIfMissing('students', ['city'], 'students_city_idx');
        $this->addIndexIfMissing('students', ['status', 'created_at'], 'students_status_created_idx');

        $this->addIndexIfMissing('enquiries', ['deleted_at', 'leadsquared_modified_at'], 'enquiries_deleted_lsq_mod_idx');
        $this->addIndexIfMissing('enquiries', ['lead_source', 'deleted_at'], 'enquiries_source_deleted_idx');
        $this->addIndexIfMissing('enquiries', ['deleted_at', 'calling_assigned_at'], 'enquiries_deleted_assigned_idx');
        $this->addIndexIfMissing('enquiries', ['deleted_at', 'latest_visit_status'], 'enquiries_deleted_visit_status_idx');

        $this->addIndexIfMissing('meta_whatsapp_messages', ['phone', 'id'], 'meta_wa_phone_id_idx');
        $this->addIndexIfMissing('meta_whatsapp_messages', ['phone', 'created_at'], 'meta_wa_phone_created_idx');

        $this->addIndexIfMissing('payments', ['payment_date', 'status'], 'payments_date_status_idx');

        $this->addIndexIfMissing('leadsquared_sync_runs', ['created_at'], 'lsq_sync_runs_created_idx');
    }

    public function down(): void
    {
        $this->dropIndexIfExists('leadsquared_sync_runs', 'lsq_sync_runs_created_idx');
        $this->dropIndexIfExists('payments', 'payments_date_status_idx');
        $this->dropIndexIfExists('meta_whatsapp_messages', 'meta_wa_phone_created_idx');
        $this->dropIndexIfExists('meta_whatsapp_messages', 'meta_wa_phone_id_idx');
        $this->dropIndexIfExists('enquiries', 'enquiries_deleted_visit_status_idx');
        $this->dropIndexIfExists('enquiries', 'enquiries_deleted_assigned_idx');
        $this->dropIndexIfExists('enquiries', 'enquiries_source_deleted_idx');
        $this->dropIndexIfExists('enquiries', 'enquiries_deleted_lsq_mod_idx');
        $this->dropIndexIfExists('students', 'students_status_created_idx');
        $this->dropIndexIfExists('students', 'students_city_idx');
        $this->dropIndexIfExists('students', 'students_alternate_mobile_idx');
    }

    /**
     * @param  list<string>  $columns
     */
    protected function addIndexIfMissing(string $table, array $columns, string $indexName): void
    {
        if (! Schema::hasTable($table) || ! Schema::hasColumns($table, $columns)) {
            return;
        }

        if (Schema::hasIndex($table, $indexName)) {
            return;
        }

        Schema::table($table, function (Blueprint $blueprint) use ($columns, $indexName): void {
            $blueprint->index($columns, $indexName);
        });
    }

    protected function dropIndexIfExists(string $table, string $indexName): void
    {
        if (! Schema::hasTable($table) || ! Schema::hasIndex($table, $indexName)) {
            return;
        }

        Schema::table($table, function (Blueprint $blueprint) use ($indexName): void {
            $blueprint->dropIndex($indexName);
        });
    }
};
