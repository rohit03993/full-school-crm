<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('website_forms', function (Blueprint $table) {
            $table->boolean('asks_one_by_one')->default(false)->after('extra_fields');
        });
    }

    public function down(): void
    {
        Schema::table('website_forms', function (Blueprint $table) {
            $table->dropColumn('asks_one_by_one');
        });
    }
};
