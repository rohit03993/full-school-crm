<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_inchat_forms', function (Blueprint $table): void {
            if (! Schema::hasColumn('whatsapp_inchat_forms', 'canvas_layout')) {
                $table->json('canvas_layout')->nullable()->after('nudge_message');
            }
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_inchat_forms', function (Blueprint $table): void {
            if (Schema::hasColumn('whatsapp_inchat_forms', 'canvas_layout')) {
                $table->dropColumn('canvas_layout');
            }
        });
    }
};
