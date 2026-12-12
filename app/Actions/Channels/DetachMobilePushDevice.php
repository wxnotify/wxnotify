<?php

namespace App\Actions\Channels;

use App\Models\NotificationChannel;
use Illuminate\Support\Arr;
use Spatie\Activitylog\Support\CauserResolver;

/**
 * Makes a phone's channel dormant instead of deleting it, so it stays on its alerts until the phone registers
 * again: forgets the push token and, when another account or sign-in now holds the phone, the app token too.
 */
class DetachMobilePushDevice
{
    public function __invoke(NotificationChannel $channel, bool $releaseToken = false): void
    {
        $channel->forceFill([
            'config' => Arr::except($channel->config ?? [], ['fcm_token']),
            'device_token_hash' => null,
            ...$releaseToken ? ['personal_access_token_id' => null] : [],
        ]);

        app(CauserResolver::class)->withCauser($channel->user, fn (): bool => $channel->save());

        $channel->unsetRelation('personalAccessToken');
    }
}
