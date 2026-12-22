<?php

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

class GeneralSettings extends Settings
{
    public bool $maintenance_mode;

    public ?string $maintenance_message;

    public bool $message_prefix_enabled;

    public string $message_prefix;

    /** ISO weekday (1 = Monday) whose first occurrence in a month is the monthly test day. */
    public int $monthly_test_weekday;

    /** ISO-8601 time the weekday last changed, so a date it moved into the past is not reported as missed. */
    public ?string $monthly_test_weekday_changed_at;

    public static function group(): string
    {
        return 'general';
    }
}
