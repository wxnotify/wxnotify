<?php

namespace App\Actions\Channels;

use App\Exceptions\TimezoneRequired;
use App\Models\NotificationChannel;
use App\Models\User;
use App\Support\Timezones;

/**
 * Opts one of the subscriber's own channels in or out of the monthly test. The opt-in time is stamped only when it
 * changes from off to on: a test opted into after this month's instant starts next month.
 */
class SetMonthlyTest
{
    /**
     * @throws TimezoneRequired
     */
    public function __invoke(User $user, NotificationChannel $channel, bool $enabled): void
    {
        abort_unless($channel->user_id === $user->id, 404);

        if ($channel->monthly_test_enabled === $enabled) {
            return;
        }

        if ($enabled && ! Timezones::isValid($user->timezone)) {
            throw new TimezoneRequired('Set your timezone in your WxNotify profile first.');
        }

        $channel->forceFill([
            'monthly_test_enabled' => $enabled,
            ...$enabled ? ['monthly_test_enabled_at' => now()] : [],
        ])->save();
    }
}
