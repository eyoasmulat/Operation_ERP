<?php

namespace App\Enums;

/**
 * Outbound interaction channels that count as a human response to a lead.
 *
 * A channel qualifies only when a person actually talked to the prospect: internal tasks and
 * automated follow-ups are planned or system work and must never start the response clock.
 */
enum ResponseChannel: string
{
    case Call = 'call';
    case Meeting = 'meeting';

    /**
     * The qualifying channel for an activity type, or null when the type does not count as a
     * response (task, follow_up and any future internal type default to not qualifying).
     */
    public static function forActivityType(ActivityType $type): ?self
    {
        return match ($type) {
            ActivityType::Call => self::Call,
            ActivityType::Meeting => self::Meeting,
            ActivityType::Task, ActivityType::FollowUp => null,
            default => null,
        };
    }
}
