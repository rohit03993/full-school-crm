<?php

namespace App\Enums;

enum LostReason: string
{
    case FeeTooHigh = 'fee_too_high';
    case JoinedCompetitor = 'joined_competitor';
    case DistanceOrTiming = 'distance_or_timing';
    case NextSession = 'next_session';
    case WrongEnquiry = 'wrong_enquiry';
    case NotEligible = 'not_eligible';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::FeeTooHigh => 'Fee too high',
            self::JoinedCompetitor => 'Joined another institute',
            self::DistanceOrTiming => 'Distance / timing issue',
            self::NextSession => 'Planning for next session',
            self::WrongEnquiry => 'Wrong / accidental enquiry',
            self::NotEligible => 'Not eligible / wrong class',
            self::Other => 'Other reason',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $case): array => [$case->value => $case->label()])
            ->all();
    }
}
