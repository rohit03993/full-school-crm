<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exam_window_subjects', function (Blueprint $table): void {
            $table->boolean('has_practical')->default(false)->after('max_marks');
            $table->unsignedSmallInteger('theory_max_marks')->nullable()->after('has_practical');
            $table->unsignedSmallInteger('practical_max_marks')->nullable()->after('theory_max_marks');
        });

        Schema::table('activity_attendances', function (Blueprint $table): void {
            $table->decimal('theory_marks', 8, 2)->nullable()->after('marks_obtained');
            $table->decimal('practical_marks', 8, 2)->nullable()->after('theory_marks');
        });
    }

    public function down(): void
    {
        Schema::table('exam_window_subjects', function (Blueprint $table): void {
            $table->dropColumn(['has_practical', 'theory_max_marks', 'practical_max_marks']);
        });

        Schema::table('activity_attendances', function (Blueprint $table): void {
            $table->dropColumn(['theory_marks', 'practical_marks']);
        });
    }
};
