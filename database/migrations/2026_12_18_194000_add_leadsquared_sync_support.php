<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('enquiries', function (Blueprint $table): void {
            if (! Schema::hasColumn('enquiries', 'leadsquared_prospect_id')) {
                $table->string('leadsquared_prospect_id', 191)
                    ->nullable()
                    ->after('website_form_id')
                    ->index();
            }

            if (! Schema::hasColumn('enquiries', 'leadsquared_meta')) {
                $table->json('leadsquared_meta')
                    ->nullable()
                    ->after('leadsquared_prospect_id');
            }
        });

        if (! Schema::hasTable('leadsquared_sync_runs')) {
            Schema::create('leadsquared_sync_runs', function (Blueprint $table): void {
                $table->id();
                $table->string('source_url', 500)->nullable();
                $table->string('synced_by_label', 120)->nullable();
                $table->unsignedInteger('received_count')->default(0);
                $table->unsignedInteger('created_count')->default(0);
                $table->unsignedInteger('existing_noted_count')->default(0);
                $table->unsignedInteger('already_synced_count')->default(0);
                $table->unsignedInteger('enrolled_noted_count')->default(0);
                $table->unsignedInteger('invalid_count')->default(0);
                $table->json('sample_results')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('leadsquared_sync_runs');

        Schema::table('enquiries', function (Blueprint $table): void {
            $columns = array_values(array_filter([
                Schema::hasColumn('enquiries', 'leadsquared_meta') ? 'leadsquared_meta' : null,
                Schema::hasColumn('enquiries', 'leadsquared_prospect_id') ? 'leadsquared_prospect_id' : null,
            ]));

            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
