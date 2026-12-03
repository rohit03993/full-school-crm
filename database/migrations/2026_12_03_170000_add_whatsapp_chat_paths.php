<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_inchat_forms', function (Blueprint $table) {
            $table->string('kind', 16)->default('form')->after('name');
            $table->text('welcome_message')->nullable()->after('button_label');
            $table->text('thanks_message')->nullable()->after('welcome_message');
            $table->text('fallback_message')->nullable()->after('thanks_message');
        });

        Schema::create('whatsapp_chat_buttons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('whatsapp_inchat_form_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->string('title', 20);
            $table->string('action', 16)->default('questions');
            $table->string('handoff_message', 300)->nullable();
            $table->timestamps();

            $table->index(['whatsapp_inchat_form_id', 'sort']);
        });

        Schema::create('whatsapp_chat_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('whatsapp_chat_button_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->string('field_type', 32);
            $table->string('label');
            $table->boolean('is_required')->default(false);
            $table->json('choices')->nullable();
            $table->timestamps();

            $table->index(['whatsapp_chat_button_id', 'sort']);
        });

        Schema::create('whatsapp_chat_sessions', function (Blueprint $table) {
            $table->id();
            $table->string('phone', 20);
            $table->foreignId('whatsapp_inchat_form_id')->constrained()->cascadeOnDelete();
            $table->foreignId('whatsapp_chat_button_id')->nullable()->constrained('whatsapp_chat_buttons')->nullOnDelete();
            $table->unsignedSmallInteger('question_index')->default(0);
            $table->json('answers')->nullable();
            $table->string('status', 32);
            $table->timestamps();

            $table->index(['phone', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_chat_sessions');
        Schema::dropIfExists('whatsapp_chat_questions');
        Schema::dropIfExists('whatsapp_chat_buttons');

        Schema::table('whatsapp_inchat_forms', function (Blueprint $table) {
            $table->dropColumn(['kind', 'welcome_message', 'thanks_message', 'fallback_message']);
        });
    }
};
