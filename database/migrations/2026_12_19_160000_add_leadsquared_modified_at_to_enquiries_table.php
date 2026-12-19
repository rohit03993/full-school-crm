<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('enquiries', function (Blueprint $table): void {
            if (! Schema::hasColumn('enquiries', 'leadsquared_modified_at')) {
                $table->timestamp('leadsquared_modified_at')
                    ->nullable()
                    ->after('leadsquared_meta')
                    ->index();
            }
        });

        // Backfill existing synced leads from leadsquared_meta->modified_on / created_on (safe, non-destructive)
        if (Schema::hasColumn('enquiries', 'leadsquared_modified_at') && Schema::hasColumn('enquiries', 'leadsquared_meta')) {
            DB::table('enquiries')
                ->whereNotNull('leadsquared_meta')
                ->whereNull('leadsquared_modified_at')
                ->orderBy('id')
                ->chunkById(200, function ($rows): void {
                    foreach ($rows as $row) {
                        $meta = is_string($row->leadsquared_meta)
                            ? json_decode($row->leadsquared_meta, true)
                            : null;

                        if (! is_array($meta)) {
                            continue;
                        }

                        $parsed = $this->parseDate($meta['modified_on'] ?? null)
                            ?? $this->parseDate($meta['created_on'] ?? null);

                        if ($parsed !== null) {
                            DB::table('enquiries')
                                ->where('id', $row->id)
                                ->update(['leadsquared_modified_at' => $parsed->format('Y-m-d H:i:s')]);
                        }
                    }
                });
        }
    }

    public function down(): void
    {
        Schema::table('enquiries', function (Blueprint $table): void {
            if (Schema::hasColumn('enquiries', 'leadsquared_modified_at')) {
                $table->dropColumn('leadsquared_modified_at');
            }
        });
    }

    private function parseDate(mixed $raw): ?Carbon
    {
        if (! is_string($raw)) {
            return null;
        }

        $value = trim(preg_replace('/\s+/', ' ', $raw) ?? '');

        if ($value === '') {
            return null;
        }

        $tz = config('app.timezone', 'Asia/Kolkata');

        $formats = [
            'd/m/Y h:i A',
            'd/m/Y h:i:s A',
            'd/m/Y H:i:s',
            'd/m/Y H:i',
            'd-m-Y h:i A',
            'd-m-Y h:i:s A',
            'd-m-Y H:i:s',
            'd-m-Y H:i',
            'Y-m-d H:i:s',
            'Y-m-d H:i',
            'd M Y h:i A',
            'd M Y, h:i A',
            'd/m/Y',
            'Y-m-d',
        ];

        foreach ($formats as $format) {
            try {
                $dt = Carbon::createFromFormat($format, $value, $tz);

                if ($dt !== false && $dt->year >= 2015 && $dt->year <= 2035) {
                    return $dt;
                }
            } catch (\Throwable) {
                // try next format
            }
        }

        try {
            $dt = Carbon::parse($value, $tz);

            if ($dt->year >= 2015 && $dt->year <= 2035) {
                return $dt;
            }
        } catch (\Throwable) {
            return null;
        }

        return null;
    }
};
