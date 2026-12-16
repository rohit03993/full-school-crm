<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('website_forms', function (Blueprint $table) {
            $table->boolean('is_contact_page')->default(false)->after('asks_one_by_one');
        });
    }

    public function down(): void
    {
        Schema::table('website_forms', function (Blueprint $table) {
            $table->dropColumn('is_contact_page');
        });
    }
};
