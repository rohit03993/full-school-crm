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
        LeadBulkImportFields::EMAIL => [
            'email', 'e mail', 'email address',
        ],
        LeadBulkImportFields::MOBILE => [
            'mobile', 'mobile number', 'phone', 'phone number', 'contact', 'contact number', 'whatsapp', 'whatsapp number', 'primary mobile',
        ],
        LeadBulkImportFields::ALTERNATE_MOBILE => [
            'alternate mobile', 'alt mobile', 'secondary mobile', 'other mobile', 'secondary phone', 'second mobile', 'second phone',
        ],
        LeadBulkImportFields::SCHOOL => [
            'school name', 'current school', 'school', 'institute name', 'institute', 'college name', 'college',
        ],
        LeadBulkImportFields::CLASS_NAME => [
            'class name', 'class', 'standard', 'std', 'grade',
        ],
        LeadBulkImportFields::ADDRESS => [
            'address', 'student address', 'home address', 'residential address', 'full address', 'permanent address',
        ],
        LeadBulkImportFields::CITY => [
            'city', 'town',
        ],
        LeadBulkImportFields::STATE => [
            'state',
        ],
        LeadBulkImportFields::PINCODE => [
            'pincode', 'pin code', 'pin', 'zip', 'postal code',
        ],
        LeadBulkImportFields::GENDER => [
            'gender', 'sex',
        ],
        LeadBulkImportFields::DATE_OF_BIRTH => [
            'dob', 'date of birth', 'birth date', 'birthdate', 'dateofbirth',
        ],
    ];

    /**
     * @var list<string>
     */
    protected array $skipHeaders = [
        'serial number', 'serial', 'sr no', 's no', 'sno', 'sl no', 'slno', 'srno', 'srl no', 'row number', 'row no',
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

            if ($field !== LeadBulkImportFields::SKIP && $field !== LeadBulkImportFields::EXTRA) {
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
        if ($header === '' || in_array($header, $this->skipHeaders, true)) {
            return LeadBulkImportFields::SKIP;
        }

        foreach ($this->aliases as $field => $aliases) {
            if (! in_array($header, $aliases, true)) {
                continue;
            }

            if (! in_array($field, $used, true)) {
                return $field;
            }

            if (
                $field === LeadBulkImportFields::MOBILE
                && ! in_array(LeadBulkImportFields::ALTERNATE_MOBILE, $used, true)
            ) {
                return LeadBulkImportFields::ALTERNATE_MOBILE;
            }
        }

        return LeadBulkImportFields::EXTRA;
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
