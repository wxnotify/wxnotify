<?php

namespace App\Actions\Schedules;

use App\Enums\ScheduleType;
use App\Models\AlertRule;
use App\Models\Location;
use App\Support\Timezones;
use Illuminate\Support\Carbon;

/**
 * The one decision of whether an alert is held right now by its rule's schedule, in the matched place's timezone,
 * else the owner's profile timezone. With neither, or no schedule, nothing is held. A tornado warning gets through
 * a schedule that says so.
 */
class IsHeldBySchedule
{
    public function __invoke(AlertRule $rule, ?Location $location, bool $tornadoWarning = false): bool
    {
        $schedule = $rule->schedule;

        if ($schedule === null || ($tornadoWarning && $schedule->send_tornado_warnings)) {
            return false;
        }

        $timezone = $location === null ? Timezones::forUser($rule->user) : Timezones::forLocation($location);

        if (! Timezones::isValid($timezone)) {
            return false;
        }

        $covered = $schedule->covers(Carbon::now($timezone));

        return $schedule->type === ScheduleType::Quiet ? $covered : ! $covered;
    }
}
