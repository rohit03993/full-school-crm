<?php

namespace App\Support;

final class LeadBulkImportFields
{
    public const NAME = 'name';

    public const FATHER_NAME = 'father_name';

    public const MOBILE = 'mobile';

    public const ALTERNATE_MOBILE = 'alternate_mobile';

    public const SCHOOL = 'school';

    public const CLASS_NAME = 'class_name';

    public const SKIP = 'skip';

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            self::SKIP => 'Skip this column',
            self::NAME => 'Student name',
            self::FATHER_NAME => 'Father name',
            self::MOBILE => 'Mobile',
            self::ALTERNATE_MOBILE => 'Second mobile',
            self::SCHOOL => 'School name',
            self::CLASS_NAME => 'Class',
        ];
    }

    /**
     * @return list<string>
     */
    public static function required(): array
    {
        return [
            self::NAME,
            self::MOBILE,
            self::SCHOOL,
        ];
    }
}
