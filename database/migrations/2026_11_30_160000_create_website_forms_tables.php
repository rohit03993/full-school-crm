<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('website_forms', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('status')->default('draft');
            $table->string('name_field')->default('name');
            $table->string('mobile_field')->default('mobile');
            $table->string('parent_field')->nullable();
            $table->boolean('whatsapp_enabled')->default(false);
            $table->foreignId('whatsapp_live_campaign_id')->nullable()->constrained('whatsapp_live_campaigns')->nullOnDelete();
            $table->json('template_fields')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('website_form_keys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('website_form_id')->constrained()->cascadeOnDelete();
            $table->string('key_hash', 64);
            $table->string('key_prefix', 20);
            $table->timestamp('revoked_at')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['website_form_id', 'revoked_at']);
        });

        Schema::create('website_form_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('website_form_id')->constrained()->cascadeOnDelete();
            $table->foreignId('enquiry_id')->nullable()->constrained()->nullOnDelete();
            $table->json('payload');
            $table->string('whatsapp_status')->default('skipped');
            $table->text('whatsapp_error')->nullable();
            $table->string('message_id')->nullable();
            $table->timestamps();

            $table->index(['website_form_id', 'created_at']);
        });

        Schema::table('enquiries', function (Blueprint $table) {
            $table->foreignId('website_form_id')->nullable()->after('lead_source')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('enquiries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('website_form_id');
        });

        Schema::dropIfExists('website_form_submissions');
        Schema::dropIfExists('website_form_keys');
        Schema::dropIfExists('website_forms');
    }
};
