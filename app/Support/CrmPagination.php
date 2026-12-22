<?php

namespace App\Support;

final class CrmPagination
{
    public const PER_PAGE = 15;

    public const LEADS_PER_PAGE = 50;

    /**
     * @return list<int>
     */
    public static function perPageOptions(): array
    {
        return [10, self::PER_PAGE];
    }

    /**
     * @return list<int>
     */
    public static function leadPerPageOptions(): array
    {
        return [15, 25, self::LEADS_PER_PAGE];
    }
}
