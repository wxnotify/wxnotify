<?php

namespace App\Actions\Schedules;

use App\Exceptions\ScheduleInUse;
use App\Models\AlertRule;
use App\Models\AlertSchedule;
use App\Models\User;
use App\Support\Units;
use Spatie\Activitylog\Support\CauserResolver;

/**
 * Deletes a schedule no alert uses.
 */
class DeleteAlertSchedule
{
    /**
     * @throws ScheduleInUse
     */
    public function __invoke(User $user, AlertSchedule $schedule): void
    {
        abort_if($schedule->user_id !== $user->id, 404);

        $alerts = $schedule->alertRules()->get();

        if ($alerts->isNotEmpty()) {
            $units = Units::for($user)->system;

            throw new ScheduleInUse($alerts->map(fn (AlertRule $alert): string => $alert->displayName($units))->values()->all());
        }

        app(CauserResolver::class)->withCauser($user, fn () => $schedule->delete());
    }
}
