<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_chat_buttons', function (Blueprint $table) {
            $table->string('image_path')->nullable()->after('menu_message');
            $table->string('image_name', 120)->nullable()->after('image_path');
            $table->string('document_path')->nullable()->after('image_name');
            $table->string('document_name', 120)->nullable()->after('document_path');
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_chat_buttons', function (Blueprint $table) {
            $table->dropColumn(['image_path', 'image_name', 'document_path', 'document_name']);
        });
    }
};
