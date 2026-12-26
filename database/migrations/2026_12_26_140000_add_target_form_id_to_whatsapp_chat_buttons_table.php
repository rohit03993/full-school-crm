<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_chat_buttons', function (Blueprint $table): void {
            if (! Schema::hasColumn('whatsapp_chat_buttons', 'target_form_id')) {
                $table->unsignedBigInteger('target_form_id')->nullable()->after('action');
                $table->index('target_form_id', 'wcb_target_form_idx');
            }
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_chat_buttons', function (Blueprint $table): void {
            if (Schema::hasColumn('whatsapp_chat_buttons', 'target_form_id')) {
                $table->dropIndex('wcb_target_form_idx');
                $table->dropColumn('target_form_id');
            }
        });
    }
};
