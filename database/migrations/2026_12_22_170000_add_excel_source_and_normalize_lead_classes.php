<?php

use App\Models\LeadTag;
use App\Support\LeadClassName;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('lead_imports') && ! Schema::hasColumn('lead_imports', 'source_name')) {
            Schema::table('lead_imports', function (Blueprint $table) {
                $table->string('source_name')->nullable()->after('original_filename');
            });
        }

        if (Schema::hasTable('enquiries') && ! Schema::hasColumn('enquiries', 'excel_source_name')) {
            Schema::table('enquiries', function (Blueprint $table) {
                $table->string('excel_source_name')->nullable()->after('lead_import_id');
            });
        }

        if (Schema::hasTable('lead_imports') && Schema::hasColumn('lead_imports', 'source_name')) {
            $imports = DB::table('lead_imports')->select('id', 'original_filename', 'source_name')->get();

            foreach ($imports as $import) {
                $sourceName = trim((string) $import->source_name);

                if ($sourceName === '') {
                    $sourceName = pathinfo((string) $import->original_filename, PATHINFO_FILENAME);
                    $sourceName = trim($sourceName) !== '' ? trim($sourceName) : 'School list';

                    DB::table('lead_imports')->where('id', $import->id)->update([
                        'source_name' => $sourceName,
                    ]);
                }

                if (Schema::hasColumn('enquiries', 'excel_source_name')) {
                    DB::table('enquiries')
                        ->where('lead_import_id', $import->id)
                        ->where(function ($query): void {
                            $query->whereNull('excel_source_name')
                                ->orWhere('excel_source_name', '');
                        })
                        ->update(['excel_source_name' => $sourceName]);
                }
            }
        }

        if (! Schema::hasTable('lead_tags')) {
            return;
        }

        $tags = LeadTag::query()
            ->where('kind', 'class')
            ->orderBy('id')
            ->get();

        foreach ($tags as $tag) {
            $normalized = LeadClassName::normalize($tag->name);

            if ($normalized === '' || $normalized === $tag->name) {
                continue;
            }

            $nameKey = mb_strtolower($normalized);
            $existing = LeadTag::query()
                ->where('kind', 'class')
                ->where('name_key', $nameKey)
                ->where('id', '!=', $tag->id)
                ->first();

            if ($existing instanceof LeadTag) {
                DB::table('enquiries')
                    ->where('lead_class_tag_id', $tag->id)
                    ->update(['lead_class_tag_id' => $existing->id]);
                $tag->delete();

                continue;
            }

            $tag->update([
                'name' => $normalized,
                'name_key' => $nameKey,
            ]);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('enquiries', 'excel_source_name')) {
            Schema::table('enquiries', function (Blueprint $table) {
                $table->dropColumn('excel_source_name');
            });
        }

        if (Schema::hasColumn('lead_imports', 'source_name')) {
            Schema::table('lead_imports', function (Blueprint $table) {
                $table->dropColumn('source_name');
            });
        }
    }
};
