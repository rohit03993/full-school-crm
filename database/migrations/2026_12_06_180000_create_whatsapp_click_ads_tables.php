<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_click_ads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name');
            $table->string('headline', 40);
            $table->text('primary_text');
            $table->string('welcome_text', 300);
            $table->string('image_path');
            $table->unsignedInteger('daily_budget_minor');
            $table->string('currency', 3)->default('INR');
            $table->unsignedTinyInteger('age_min')->default(18);
            $table->unsignedTinyInteger('age_max')->default(65);
            $table->string('country', 2)->default('IN');
            $table->string('city_key')->nullable();
            $table->string('city_name')->nullable();
            $table->string('meta_campaign_id')->nullable();
            $table->string('meta_adset_id')->nullable();
            $table->string('meta_creative_id')->nullable();
            $table->string('meta_ad_id')->nullable();
            $table->string('image_hash')->nullable();
            $table->string('status', 16)->default('paused');
            $table->text('last_error')->nullable();
            $table->decimal('spend_amount', 12, 2)->nullable();
            $table->unsignedInteger('impressions')->nullable();
            $table->unsignedInteger('clicks')->nullable();
            $table->timestamp('insights_synced_at')->nullable();
            $table->timestamps();
        });

        Schema::create('whatsapp_click_ad_chats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('whatsapp_click_ad_id')->nullable()->constrained('whatsapp_click_ads')->nullOnDelete();
            $table->string('meta_ad_id')->nullable();
            $table->string('phone', 20);
            $table->string('wamid')->unique();
            $table->string('headline')->nullable();
            $table->foreignId('enquiry_id')->nullable()->constrained('enquiries')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index('phone');
            $table->index('meta_ad_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_click_ad_chats');
        Schema::dropIfExists('whatsapp_click_ads');
    }
};
