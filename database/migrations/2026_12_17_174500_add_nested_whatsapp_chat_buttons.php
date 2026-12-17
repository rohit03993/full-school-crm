<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_chat_buttons', function (Blueprint $table) {
            $table->unsignedBigInteger('parent_id')->nullable()->after('whatsapp_inchat_form_id');
            $table->string('menu_message', 500)->nullable()->after('handoff_message');
            $table->index('parent_id');
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_chat_buttons', function (Blueprint $table) {
            $table->dropIndex(['parent_id']);
            $table->dropColumn(['parent_id', 'menu_message']);
        });
    }
};
