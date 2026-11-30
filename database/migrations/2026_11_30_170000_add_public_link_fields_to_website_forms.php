<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('website_forms', function (Blueprint $table) {
            $table->string('website_url')->nullable()->after('slug');
            $table->json('extra_fields')->nullable()->after('parent_field');
        });
    }

    public function down(): void
    {
        Schema::table('website_forms', function (Blueprint $table) {
            $table->dropColumn(['website_url', 'extra_fields']);
        });
    }
};
