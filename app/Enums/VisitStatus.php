<?php

namespace App\Enums;

enum VisitStatus: string
{
    case NotCalled = 'not_called';
    case Interested = 'interested';
    case FollowUpRequired = 'follow_up_required';
    case VisitScheduled = 'visit_scheduled';
    case AdmissionReady = 'admission_ready';
    case NotInterested = 'not_interested';
    case Unreachable = 'unreachable';
    case Joined = 'joined';

    public function label(): string
    {
        return match ($this) {
            self::NotCalled => 'Not Called Yet',
            self::Interested => 'Interested',
            self::FollowUpRequired => 'Follow-up Required',
            self::VisitScheduled => 'Visit Scheduled',
            self::AdmissionReady => 'Admission Ready',
            self::NotInterested => 'Not Interested',
            self::Unreachable => 'Unreachable',
            self::Joined => 'Joined',
        };
    }

    /**
     * Tone for x-crm.badge.
     */
    public function tone(): string
    {
        return match ($this) {
            self::Joined => 'success',
            self::AdmissionReady, self::Interested, self::VisitScheduled => 'info',
            self::FollowUpRequired => 'warning',
            self::NotInterested, self::Unreachable => 'danger',
            self::NotCalled => 'gray',
        };
    }

    /**
     * Status choices selectable after an actual call or campus meeting.
     * Excludes pre-call ("Not Called Yet") and auto-closed ("Unreachable").
     *
     * @return list<self>
     */
    public static function callableOutcomes(): array
    {
        return [
            self::Interested,
            self::FollowUpRequired,
            self::VisitScheduled,
            self::AdmissionReady,
            self::NotInterested,
            self::Joined,
        ];
    }

    /**
     * Closed / lost lead statuses moved out of the active calling queue.
     *
     * @return list<string>
     */
    public static function closedValues(): array
    {
        return [
            self::NotInterested->value,
            self::Unreachable->value,
        ];
    }

    /**
     * All terminal lead statuses (lost/unreachable AND converted/joined) excluded from
     * active calling queues, active assigned lists, and active lead follow-ups.
     *
     * @return list<string>
     */
    public static function terminalValues(): array
    {
        return [
            self::NotInterested->value,
            self::Unreachable->value,
            self::Joined->value,
        ];
    }

    public function isClosed(): bool
    {
        return in_array($this, [self::NotInterested, self::Unreachable], true);
    }
}
