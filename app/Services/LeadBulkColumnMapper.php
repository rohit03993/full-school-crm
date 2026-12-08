<?php

namespace App\Services;

use App\Support\LeadBulkImportFields;

class LeadBulkColumnMapper
{
    /**
     * @var array<string, list<string>>
     */
    protected array $aliases = [
        LeadBulkImportFields::NAME => [
            'name', 'student name', 'student', 'full name', 'candidate name',
        ],
        LeadBulkImportFields::FATHER_NAME => [
            'father name', 'fathers name', "father's name", 'father', 'guardian name', 'parent name',
        ],
        LeadBulkImportFields::MOBILE => [
            'mobile', 'mobile number', 'phone', 'phone number', 'contact', 'contact number', 'whatsapp', 'whatsapp number', 'primary mobile',
        ],
        LeadBulkImportFields::ALTERNATE_MOBILE => [
            'alternate mobile', 'alt mobile', 'secondary mobile', 'other mobile', 'secondary phone', 'second mobile',
        ],
        LeadBulkImportFields::SCHOOL => [
            'school name', 'current school', 'school', 'institute name', 'institute', 'college name', 'college',
        ],
        LeadBulkImportFields::CLASS_NAME => [
            'class name', 'class', 'standard', 'std', 'grade',
        ],
    ];

    /**
     * @param  list<string|null>  $headers
     * @return array<int, string>
     */
    public function guess(array $headers): array
    {
        $mapping = [];
        $used = [];

        foreach ($headers as $index => $header) {
            $field = $this->match($this->normalize($header), $used);
            $mapping[$index] = $field;

            if ($field !== LeadBulkImportFields::SKIP) {
                $used[] = $field;
            }
        }

        return $mapping;
    }

    /**
     * @param  array<int, string>  $columnMapping
     * @return list<string>
     */
    public function missingRequired(array $columnMapping): array
    {
        $mapped = array_values(array_unique($columnMapping));

        return array_values(array_diff(LeadBulkImportFields::required(), $mapped));
    }

    /**
     * @param  list<string>  $used
     */
    protected function match(string $header, array $used): string
    {
        if ($header === '') {
            return LeadBulkImportFields::SKIP;
        }

        foreach ($this->aliases as $field => $aliases) {
            if (in_array($field, $used, true)) {
                continue;
            }

            if (in_array($header, $aliases, true)) {
                return $field;
            }
        }

        return LeadBulkImportFields::SKIP;
    }

    protected function normalize(?string $header): string
    {
        $header = mb_strtolower(trim((string) $header));
        $header = str_replace(['’', "'"], '', $header);
        $header = preg_replace('/[^a-z0-9\s]+/', ' ', $header) ?? '';
        $header = preg_replace('/\s+/', ' ', $header) ?? '';

        return trim($header);
    }
}
