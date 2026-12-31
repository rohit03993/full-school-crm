<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('enquiries', function (Blueprint $table): void {
            if (! Schema::hasColumn('enquiries', 'lost_reason')) {
                $table->string('lost_reason', 40)->nullable()->after('latest_visit_status')->index();
            }
        });

        Schema::table('student_calls', function (Blueprint $table): void {
            if (! Schema::hasColumn('student_calls', 'lost_reason')) {
                $table->string('lost_reason', 40)->nullable()->after('visit_status_changed_to')->index();
            }

            if (! Schema::hasColumn('student_calls', 'followup_resolved_at')) {
                $table->timestamp('followup_resolved_at')->nullable()->after('next_followup_at');
                $table->index(['student_id', 'user_id', 'followup_resolved_at'], 'student_calls_followup_open_idx');
            }
        });
    }

    public function down(): void
    {
        Schema::table('student_calls', function (Blueprint $table): void {
            if (Schema::hasColumn('student_calls', 'followup_resolved_at')) {
                $table->dropIndex('student_calls_followup_open_idx');
                $table->dropColumn('followup_resolved_at');
            }

            if (Schema::hasColumn('student_calls', 'lost_reason')) {
                $table->dropColumn('lost_reason');
            }
        });

        Schema::table('enquiries', function (Blueprint $table): void {
            if (Schema::hasColumn('enquiries', 'lost_reason')) {
                $table->dropColumn('lost_reason');
            }
        });
    }
};
