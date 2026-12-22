<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('meta_whatsapp_templates', 'crm_audience')) {
            Schema::table('meta_whatsapp_templates', function (Blueprint $table): void {
                $table->string('crm_audience', 20)->default('both')->index()->after('is_active');
            });
        }

        if (! Schema::hasColumn('whatsapp_templates', 'crm_audience')) {
            Schema::table('whatsapp_templates', function (Blueprint $table): void {
                $table->string('crm_audience', 20)->default('both')->index()->after('is_active');
            });
        }

        // Auto-tag built-in system / academic / fee / attendance / homework templates to Academics
        // so Marketing & Counselors never see internal student-only or OTP templates in Lead dropdowns.
        $academicPrefixes = [
            'fee_reminder%',
            'homework%',
            'punch_%',
            'student_punch%',
            'staff_punch%',
            'test_marks%',
            'student_report%',
            'login_otp%',
        ];

        foreach (['meta_whatsapp_templates', 'whatsapp_templates'] as $tableName) {
            DB::table($tableName)
                ->where(function ($query) use ($academicPrefixes): void {
                    foreach ($academicPrefixes as $prefix) {
                        $query->orWhere('name', 'like', $prefix);
                    }
                })
                ->update(['crm_audience' => 'academics']);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('meta_whatsapp_templates', 'crm_audience')) {
            Schema::table('meta_whatsapp_templates', function (Blueprint $table): void {
                $table->dropIndex(['crm_audience']);
                $table->dropColumn('crm_audience');
            });
        }

        if (Schema::hasColumn('whatsapp_templates', 'crm_audience')) {
            Schema::table('whatsapp_templates', function (Blueprint $table): void {
                $table->dropIndex(['crm_audience']);
                $table->dropColumn('crm_audience');
            });
        }
    }
};
