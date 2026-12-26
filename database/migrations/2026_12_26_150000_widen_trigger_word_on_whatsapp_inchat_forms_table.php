<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_inchat_forms', function (Blueprint $table): void {
            $table->string('trigger_word', 100)->change();
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_inchat_forms', function (Blueprint $table): void {
            $table->string('trigger_word', 20)->change();
        });
    }
};
