<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Recover cleanly if a previous MySQL run created the table before hitting the 64-char index limit.
        Schema::dropIfExists('whatsapp_template_button_clicks');

        Schema::create('whatsapp_template_button_clicks', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('meta_whatsapp_template_id')->nullable();
            $table->string('template_name');
            $table->unsignedBigInteger('whatsapp_campaign_id')->nullable();
            $table->unsignedBigInteger('whatsapp_campaign_recipient_id')->nullable();
            $table->unsignedBigInteger('outbound_message_id')->nullable();
            $table->unsignedBigInteger('inbound_message_id')->nullable();
            $table->unsignedBigInteger('student_id')->nullable();
            $table->string('phone', 32);
            $table->string('button_text', 120);
            $table->string('button_payload', 255)->nullable();
            $table->string('context_wamid', 191)->nullable();
            $table->string('inbound_wamid', 191)->nullable();
            $table->timestamp('clicked_at');
            $table->timestamps();

            $table->index('meta_whatsapp_template_id', 'wtbc_meta_template_idx');
            $table->index('template_name', 'wtbc_template_name_idx');
            $table->index('whatsapp_campaign_id', 'wtbc_campaign_idx');
            $table->index('whatsapp_campaign_recipient_id', 'wtbc_recipient_idx');
            $table->index('inbound_message_id', 'wtbc_inbound_msg_idx');
            $table->index('student_id', 'wtbc_student_idx');
            $table->index('phone', 'wtbc_phone_idx');
            $table->index('button_text', 'wtbc_button_text_idx');
            $table->index('context_wamid', 'wtbc_context_wamid_idx');
            $table->unique('inbound_wamid', 'wtbc_inbound_wamid_uniq');
            $table->index('clicked_at', 'wtbc_clicked_at_idx');
            $table->index(['template_name', 'button_text'], 'wtbc_template_button_idx');
            $table->index(['whatsapp_campaign_id', 'button_text'], 'wtbc_campaign_button_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_template_button_clicks');
    }
};
