<?php

namespace App\Enums;

use App\Models\Student;

enum WhatsAppTemplateAudience: string
{
    case Marketing = 'marketing';
    case Academics = 'academics';
    case Both = 'both';

    public function label(): string
    {
        return match ($this) {
            self::Marketing => 'Marketing (Leads & Counselors)',
            self::Academics => 'Academics (Enrolled Students)',
            self::Both => 'Both Teams (Marketing & Academics)',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::Marketing => 'Marketing',
            self::Academics => 'Academics',
            self::Both => 'Both',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Marketing => 'warning',
            self::Academics => 'info',
            self::Both => 'gray',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::Marketing->value => self::Marketing->label(),
            self::Academics->value => self::Academics->label(),
            self::Both->value => self::Both->label(),
        ];
    }

    public static function forStudent(?Student $student): self
    {
        return $student?->status === StudentStatus::Enrolled
            ? self::Academics
            : self::Marketing;
    }

    /**
     * @return list<string>
     */
    public function allowedValues(): array
    {
        return match ($this) {
            self::Marketing => [self::Marketing->value, self::Both->value],
            self::Academics => [self::Academics->value, self::Both->value],
            self::Both => [self::Marketing->value, self::Academics->value, self::Both->value],
        };
    }
}
