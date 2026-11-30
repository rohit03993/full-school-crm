<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->dropUnique(['mobile']);
        });

        Schema::table('students', function (Blueprint $table) {
            $table->index('mobile', 'students_mobile_index');
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->dropIndex('students_mobile_index');
        });

        Schema::table('students', function (Blueprint $table) {
            $table->unique('mobile');
        });
    }
};
