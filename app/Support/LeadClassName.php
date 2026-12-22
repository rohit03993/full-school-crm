<?php

namespace App\Support;

final class LeadClassName
{
    /**
     * @var array<string, int>
     */
    private const ROMAN = [
        'xii' => 12,
        'xi' => 11,
        'x' => 10,
        'ix' => 9,
        'viii' => 8,
        'vii' => 7,
        'vi' => 6,
        'v' => 5,
        'iv' => 4,
        'iii' => 3,
        'ii' => 2,
        'i' => 1,
    ];

    /**
     * @var array<string, int>
     */
    private const WORDS = [
        'one' => 1,
        'two' => 2,
        'three' => 3,
        'four' => 4,
        'five' => 5,
        'six' => 6,
        'seven' => 7,
        'eight' => 8,
        'nine' => 9,
        'ten' => 10,
        'eleven' => 11,
        'twelve' => 12,
        'first' => 1,
        'second' => 2,
        'third' => 3,
        'fourth' => 4,
        'fifth' => 5,
        'sixth' => 6,
        'seventh' => 7,
        'eighth' => 8,
        'ninth' => 9,
        'tenth' => 10,
        'eleventh' => 11,
        'twelfth' => 12,
    ];

    public static function normalize(?string $raw): string
    {
        $value = preg_replace('/\s+/u', ' ', trim((string) $raw)) ?? '';
        $value = trim($value);

        if ($value === '') {
            return '';
        }

        $lower = mb_strtolower($value);
        $lower = preg_replace('/^(class|std|standard|grade)\s+/u', '', $lower) ?? $lower;
        $lower = trim($lower);
        $lower = preg_replace('/\s+(class|std|standard|grade)$/u', '', $lower) ?? $lower;
        $lower = trim($lower);

        if (preg_match('/^0*(\d{1,2})$/', $lower, $matches) === 1) {
            $number = (int) $matches[1];

            if ($number >= 1 && $number <= 12) {
                return (string) $number;
            }
        }

        if (isset(self::ROMAN[$lower])) {
            return (string) self::ROMAN[$lower];
        }

        if (isset(self::WORDS[$lower])) {
            return (string) self::WORDS[$lower];
        }

        return $value;
    }

    public static function display(?string $raw): string
    {
        $normalized = self::normalize($raw);

        if ($normalized === '') {
            return '';
        }

        return ctype_digit($normalized) ? 'Class '.$normalized : $normalized;
    }

    public static function sortKey(?string $raw): string
    {
        $normalized = self::normalize($raw);

        if (ctype_digit($normalized)) {
            return str_pad($normalized, 2, '0', STR_PAD_LEFT);
        }

        return mb_strtolower($normalized);
    }
}
