<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('enquiries') || Schema::hasColumn('enquiries', 'lead_import_id')) {
            return;
        }

        Schema::table('enquiries', function (Blueprint $table) {
            $table->foreignId('lead_import_id')
                ->nullable()
                ->after('lead_class_tag_id')
                ->constrained('lead_imports')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('enquiries', 'lead_import_id')) {
            return;
        }

        Schema::table('enquiries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('lead_import_id');
        });
    }
};
