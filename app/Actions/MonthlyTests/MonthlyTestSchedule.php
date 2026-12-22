<?php

namespace App\Actions\MonthlyTests;

use App\Models\User;
use App\Settings\GeneralSettings;
use App\Support\Timezones;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * This month's monthly-test instant for one account: the first staff-chosen weekday of the month, at the account's
 * chosen time, both in the account's timezone ("this month" included). Null without a valid timezone.
 */
class MonthlyTestSchedule
{
    public function __invoke(User $user, CarbonInterface $now): ?CarbonImmutable
    {
        if (! Timezones::isValid($user->timezone)) {
            return null;
        }

        $first = CarbonImmutable::instance($now)->setTimezone($user->timezone)->startOfMonth();
        $weekday = app(GeneralSettings::class)->monthly_test_weekday;

        return $first
            ->addDays(($weekday - $first->dayOfWeekIso + 7) % 7)
            ->setTimeFromTimeString($user->monthly_test_time ?? '10:00');
    }
}
