<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('whatsapp_conversations')) {
            return;
        }

        Schema::create('whatsapp_conversations', function (Blueprint $table): void {
            $table->id();
            $table->string('phone', 32)->unique();
            $table->unsignedBigInteger('student_id')->nullable()->index();
            $table->unsignedBigInteger('staff_user_id')->nullable();
            $table->string('contact_name', 191)->default('Unknown');
            $table->string('phone_display', 64)->default('');
            $table->string('contact_kind', 24)->default('unknown');
            $table->json('contact_tags')->nullable();
            $table->string('lead_status', 40)->nullable();
            $table->boolean('is_linked')->default(true);
            $table->unsignedBigInteger('last_message_id')->nullable();
            $table->string('last_direction', 16)->default('outbound');
            $table->string('last_preview', 500)->nullable();
            $table->timestamp('last_at')->nullable();
            $table->boolean('needs_reply')->default(false);
            $table->boolean('last_send_failed')->default(false);
            $table->timestamp('session_expires_at')->nullable();
            $table->json('seen_by')->nullable();
            $table->timestamps();

            $table->index(['last_at'], 'wa_conv_last_at_idx');
            $table->index(['needs_reply', 'last_at'], 'wa_conv_reply_idx');
            $table->index(['last_send_failed', 'last_at'], 'wa_conv_failed_idx');
            $table->index(['contact_kind', 'last_at'], 'wa_conv_kind_last_at_idx');
            $table->index(['contact_kind', 'needs_reply', 'last_at'], 'wa_conv_kind_reply_idx');
            $table->index(['contact_kind', 'last_send_failed', 'last_at'], 'wa_conv_kind_failed_idx');
            $table->index(['contact_kind', 'lead_status', 'last_at'], 'wa_conv_kind_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_conversations');
    }
};
