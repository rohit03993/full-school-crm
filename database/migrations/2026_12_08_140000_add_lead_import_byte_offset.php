<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('lead_imports') || Schema::hasColumn('lead_imports', 'rows_byte_offset')) {
            return;
        }

        Schema::table('lead_imports', function (Blueprint $table) {
            $table->unsignedBigInteger('rows_byte_offset')->default(0)->after('processed_rows');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('lead_imports', 'rows_byte_offset')) {
            return;
        }

        Schema::table('lead_imports', function (Blueprint $table) {
            $table->dropColumn('rows_byte_offset');
        });
    }
};
