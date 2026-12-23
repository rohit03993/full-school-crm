<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['meta_whatsapp_templates', 'whatsapp_templates'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
                if (! Schema::hasColumn($tableName, 'crm_label')) {
                    $table->string('crm_label', 120)->nullable()->after('crm_audience');
                }

                if (! Schema::hasColumn($tableName, 'is_quick_pick')) {
                    $table->boolean('is_quick_pick')->default(false)->index()->after('crm_label');
                }
            });
        }
    }

    public function down(): void
    {
        foreach (['meta_whatsapp_templates', 'whatsapp_templates'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
                if (Schema::hasColumn($tableName, 'is_quick_pick')) {
                    $table->dropIndex([$tableName.'_is_quick_pick_index']);
                    $table->dropColumn('is_quick_pick');
                }

                if (Schema::hasColumn($tableName, 'crm_label')) {
                    $table->dropColumn('crm_label');
                }
            });
        }
    }
};
