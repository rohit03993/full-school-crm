<?php

namespace App\Support;

class ReportCsvExporter
{
    /**
     * Neutralize spreadsheet formula injection (CSV/DDE) while keeping plain negative numbers intact.
     */
    public static function sanitizeCell(string|int|float|null $value): string|int|float|null
    {
        if (! is_string($value) || $value === '') {
            return $value;
        }

        $trimmed = ltrim($value, " \t\r\n");

        if ($trimmed === '') {
            return $value;
        }

        $first = $trimmed[0];

        if (in_array($first, ['=', '+', '@'], true) || in_array($value[0], ["\t", "\r"], true)) {
            return "'".$value;
        }

        if ($first === '-' && ! is_numeric($trimmed)) {
            return "'".$value;
        }

        return $value;
    }

    /**
     * @param  array<int, string|int|float|null>  $row
     * @return array<int, string|int|float|null>
     */
    public static function sanitizeRow(array $row): array
    {
        return array_map(self::sanitizeCell(...), $row);
    }

    /**
     * @param  array{
     *     title: string,
     *     columns: array<int, string>,
     *     rows: array<int, array<int, string|int|float|null>>
     * }  $report
     */
    public static function export(array $report): string
    {
        $handle = fopen('php://temp', 'r+');

        fputcsv($handle, self::sanitizeRow($report['columns']));

        foreach ($report['rows'] as $row) {
            fputcsv($handle, self::sanitizeRow($row));
        }

        rewind($handle);
        $csv = stream_get_contents($handle) ?: '';
        fclose($handle);

        return $csv;
    }
}
