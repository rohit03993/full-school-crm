<?php

namespace App\Enums;

enum LeadTagKind: string
{
    case School = 'school';
    case ClassName = 'class';

    public function label(): string
    {
        return match ($this) {
            self::School => 'School',
            self::ClassName => 'Class',
        };
    }
}
