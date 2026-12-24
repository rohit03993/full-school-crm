<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_inchat_forms', function (Blueprint $table): void {
            if (! Schema::hasColumn('whatsapp_inchat_forms', 'is_welcome_fallback')) {
                $table->boolean('is_welcome_fallback')->default(false)->index()->after('nudge_message');
            }
        });

        Schema::table('whatsapp_chat_buttons', function (Blueprint $table): void {
            if (! Schema::hasColumn('whatsapp_chat_buttons', 'video_path')) {
                $table->string('video_path', 255)->nullable()->after('document_name');
            }

            if (! Schema::hasColumn('whatsapp_chat_buttons', 'video_name')) {
                $table->string('video_name', 120)->nullable()->after('video_path');
            }

            if (! Schema::hasColumn('whatsapp_chat_buttons', 'location_name')) {
                $table->string('location_name', 120)->nullable()->after('video_name');
            }

            if (! Schema::hasColumn('whatsapp_chat_buttons', 'location_address')) {
                $table->string('location_address', 255)->nullable()->after('location_name');
            }

            if (! Schema::hasColumn('whatsapp_chat_buttons', 'location_lat')) {
                $table->decimal('location_lat', 10, 7)->nullable()->after('location_address');
            }

            if (! Schema::hasColumn('whatsapp_chat_buttons', 'location_lng')) {
                $table->decimal('location_lng', 10, 7)->nullable()->after('location_lat');
            }
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_chat_buttons', function (Blueprint $table): void {
            foreach (['location_lng', 'location_lat', 'location_address', 'location_name', 'video_name', 'video_path'] as $col) {
                if (Schema::hasColumn('whatsapp_chat_buttons', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('whatsapp_inchat_forms', function (Blueprint $table): void {
            if (Schema::hasColumn('whatsapp_inchat_forms', 'is_welcome_fallback')) {
                $table->dropIndex(['is_welcome_fallback']);
                $table->dropColumn('is_welcome_fallback');
            }
        });
    }
};
