<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_template_button_clicks', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('meta_whatsapp_template_id')->nullable()->index();
            $table->string('template_name')->index();
            $table->unsignedBigInteger('whatsapp_campaign_id')->nullable()->index();
            $table->unsignedBigInteger('whatsapp_campaign_recipient_id')->nullable()->index();
            $table->unsignedBigInteger('outbound_message_id')->nullable();
            $table->unsignedBigInteger('inbound_message_id')->nullable()->index();
            $table->unsignedBigInteger('student_id')->nullable()->index();
            $table->string('phone', 32)->index();
            $table->string('button_text', 120)->index();
            $table->string('button_payload', 255)->nullable();
            $table->string('context_wamid', 191)->nullable()->index();
            $table->string('inbound_wamid', 191)->nullable()->unique();
            $table->timestamp('clicked_at')->index();
            $table->timestamps();

            $table->index(['template_name', 'button_text'], 'wtbc_template_button_idx');
            $table->index(['whatsapp_campaign_id', 'button_text'], 'wtbc_campaign_button_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_template_button_clicks');
    }
};
