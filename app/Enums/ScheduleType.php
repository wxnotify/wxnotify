<?php

namespace App\Enums;

/**
 * Whether a schedule's hours are when the subscriber wants alerts (active) or does not (quiet).
 */
enum ScheduleType: string
{
    case Active = 'active';
    case Quiet = 'quiet';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Active: only notify during these hours',
            self::Quiet => 'Quiet: hold alerts during these hours',
        };
    }
}
