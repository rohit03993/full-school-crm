<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lead_tags', function (Blueprint $table) {
            $table->id();
            $table->string('kind');
            $table->string('name');
            $table->string('name_key');
            $table->timestamps();

            $table->unique(['kind', 'name_key']);
        });

        Schema::create('lead_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('original_filename');
            $table->string('rows_path')->nullable();
            $table->string('status')->default('processing');
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('processed_rows')->default(0);
            $table->unsignedInteger('created_count')->default(0);
            $table->unsignedInteger('skipped_existing_lead')->default(0);
            $table->unsignedInteger('skipped_enrolled')->default(0);
            $table->unsignedInteger('skipped_invalid')->default(0);
            $table->json('school_counts')->nullable();
            $table->json('class_counts')->nullable();
            $table->json('skipped_samples')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps();
        });

        Schema::table('enquiries', function (Blueprint $table) {
            $table->foreignId('lead_school_tag_id')->nullable()->after('lead_source')->constrained('lead_tags')->nullOnDelete();
            $table->foreignId('lead_class_tag_id')->nullable()->after('lead_school_tag_id')->constrained('lead_tags')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('enquiries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('lead_school_tag_id');
            $table->dropConstrainedForeignId('lead_class_tag_id');
        });

        Schema::dropIfExists('lead_imports');
        Schema::dropIfExists('lead_tags');
    }
};
