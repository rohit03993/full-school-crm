<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_inchat_forms', function (Blueprint $table): void {
            if (! Schema::hasColumn('whatsapp_inchat_forms', 'nudge_enabled')) {
                $table->boolean('nudge_enabled')->default(false)->after('assign_to_user_id');
            }

            if (! Schema::hasColumn('whatsapp_inchat_forms', 'nudge_delay_minutes')) {
                $table->unsignedSmallInteger('nudge_delay_minutes')->default(30)->after('nudge_enabled');
            }

            if (! Schema::hasColumn('whatsapp_inchat_forms', 'nudge_message')) {
                $table->text('nudge_message')->nullable()->after('nudge_delay_minutes');
            }
        });

        Schema::table('whatsapp_chat_sessions', function (Blueprint $table): void {
            if (! Schema::hasColumn('whatsapp_chat_sessions', 'nudged_at')) {
                $table->timestamp('nudged_at')->nullable()->index()->after('status');
            }
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_chat_sessions', function (Blueprint $table): void {
            if (Schema::hasColumn('whatsapp_chat_sessions', 'nudged_at')) {
                $table->dropIndex(['nudged_at']);
                $table->dropColumn('nudged_at');
            }
        });

        Schema::table('whatsapp_inchat_forms', function (Blueprint $table): void {
            foreach (['nudge_message', 'nudge_delay_minutes', 'nudge_enabled'] as $col) {
                if (Schema::hasColumn('whatsapp_inchat_forms', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
