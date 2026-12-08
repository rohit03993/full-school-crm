<?php

namespace App\Services;

use App\Enums\NumberSequenceType;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class NumberGeneratorService
{
    public function generate(NumberSequenceType|string $type, ?int $year = null): string
    {
        $sequenceType = $type instanceof NumberSequenceType
            ? $type
            : NumberSequenceType::from($type);

        $year ??= (int) now()->format('Y');

        $nextNumber = DB::transaction(function () use ($sequenceType, $year): int {
            for ($attempt = 0; $attempt < 3; $attempt++) {
                $sequence = DB::table('number_sequences')
                    ->where('type', $sequenceType->value)
                    ->where('year', $year)
                    ->lockForUpdate()
                    ->first();

                if ($sequence) {
                    $nextNumber = $sequence->last_number + 1;

                    DB::table('number_sequences')
                        ->where('id', $sequence->id)
                        ->update([
                            'last_number' => $nextNumber,
                            'updated_at' => now(),
                        ]);

                    return $nextNumber;
                }

                try {
                    DB::table('number_sequences')->insert([
                        'type' => $sequenceType->value,
                        'year' => $year,
                        'last_number' => 1,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);

                    return 1;
                } catch (QueryException $exception) {
                    if ($attempt === 2) {
                        throw $exception;
                    }
                }
            }

            return 1;
        });

        return sprintf(
            '%s-%d-%06d',
            $sequenceType->prefix(),
            $year,
            $nextNumber,
        );
    }

    /**
     * Reserve a block of numbers in one lock. Returns the formatted numbers in order.
     *
     * @return list<string>
     */
    public function allocate(NumberSequenceType|string $type, int $count, ?int $year = null): array
    {
        if ($count < 1) {
            return [];
        }

        $sequenceType = $type instanceof NumberSequenceType
            ? $type
            : NumberSequenceType::from($type);

        $year ??= (int) now()->format('Y');

        $first = DB::transaction(function () use ($sequenceType, $year, $count): int {
            $sequence = DB::table('number_sequences')
                ->where('type', $sequenceType->value)
                ->where('year', $year)
                ->lockForUpdate()
                ->first();

            if ($sequence) {
                $first = (int) $sequence->last_number + 1;

                DB::table('number_sequences')
                    ->where('id', $sequence->id)
                    ->update([
                        'last_number' => (int) $sequence->last_number + $count,
                        'updated_at' => now(),
                    ]);

                return $first;
            }

            DB::table('number_sequences')->insert([
                'type' => $sequenceType->value,
                'year' => $year,
                'last_number' => $count,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return 1;
        });

        $numbers = [];

        for ($offset = 0; $offset < $count; $offset++) {
            $numbers[] = sprintf(
                '%s-%d-%06d',
                $sequenceType->prefix(),
                $year,
                $first + $offset,
            );
        }

        return $numbers;
    }
}
