<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_inchat_forms', function (Blueprint $table): void {
            if (! Schema::hasColumn('whatsapp_inchat_forms', 'trigger_keywords')) {
                $table->text('trigger_keywords')->nullable()->after('trigger_word');
            }

            if (! Schema::hasColumn('whatsapp_inchat_forms', 'default_stream')) {
                $table->string('default_stream', 60)->nullable()->after('fallback_message');
            }

            if (! Schema::hasColumn('whatsapp_inchat_forms', 'assign_to_user_id')) {
                $table->unsignedBigInteger('assign_to_user_id')->nullable()->index()->after('default_stream');
            }
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_inchat_forms', function (Blueprint $table): void {
            if (Schema::hasColumn('whatsapp_inchat_forms', 'assign_to_user_id')) {
                $table->dropIndex(['assign_to_user_id']);
                $table->dropColumn('assign_to_user_id');
            }

            if (Schema::hasColumn('whatsapp_inchat_forms', 'default_stream')) {
                $table->dropColumn('default_stream');
            }

            if (Schema::hasColumn('whatsapp_inchat_forms', 'trigger_keywords')) {
                $table->dropColumn('trigger_keywords');
            }
        });
    }
};
