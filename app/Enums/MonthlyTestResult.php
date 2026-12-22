<?php

namespace App\Enums;

/**
 * What became of a channel's monthly test for the month in `monthly_test_period`.
 */
enum MonthlyTestResult: string
{
    case Sending = 'sending';
    case Sent = 'sent';
    case Failed = 'failed';
    case SkippedSevereWeather = 'skipped_severe_weather';
    case SkippedOutlookUnavailable = 'skipped_outlook_unavailable';
    case SkippedUnavailable = 'skipped_unavailable';
    case NotSent = 'not_sent';

    public function label(): string
    {
        return match ($this) {
            self::Sending => 'Sending',
            self::Sent => 'Sent',
            self::Failed => 'Failed',
            self::SkippedSevereWeather => 'Skipped due to severe weather',
            self::SkippedOutlookUnavailable => 'Skipped: could not check the severe weather outlook',
            self::SkippedUnavailable => 'Skipped: WxNotify was unavailable at the scheduled time',
            self::NotSent => 'Not sent',
        };
    }
}
