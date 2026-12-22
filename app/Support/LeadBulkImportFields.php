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

    public const ADDRESS = 'address';

    public const CITY = 'city';

    public const STATE = 'state';

    public const PINCODE = 'pincode';

    public const EMAIL = 'email';

    public const GENDER = 'gender';

    public const DATE_OF_BIRTH = 'date_of_birth';

    public const EXTRA = 'extra';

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
            self::ADDRESS => 'Address',
            self::CITY => 'City',
            self::STATE => 'State',
            self::PINCODE => 'Pincode',
            self::EMAIL => 'Email',
            self::GENDER => 'Gender',
            self::DATE_OF_BIRTH => 'Date of birth',
            self::EXTRA => 'Keep as extra detail',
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
        ];
    }

    /**
     * @return list<string>
     */
    public static function profileFields(): array
    {
        return [
            self::ADDRESS,
            self::CITY,
            self::STATE,
            self::PINCODE,
            self::EMAIL,
            self::GENDER,
            self::DATE_OF_BIRTH,
        ];
    }
}
