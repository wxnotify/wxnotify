<?php

namespace App\Actions\PlaceFiles;

use App\Enums\LocationType;
use App\Models\Location;
use App\Models\User;

/**
 * The subscriber's own phone and Traccar positions as markers, each with its fix time in the subscriber's
 * timezone in the hover text. Only a position fixed within `wxnotify.place_files.live_max_age_minutes` is drawn, so
 * a stale fix never reads as current; a phone that signed out or stopped sharing and a Traccar device the server no
 * longer has are left out, as is anything without a fix.
 */
class RenderLivePlacefile
{
    private const REFRESH_SECONDS = 60;

    public function __invoke(User $user): string
    {
        $file = new PlacefileWriter('WxNotify Live Position', self::REFRESH_SECONDS);
        $timezone = $user->timezone ?: config('app.timezone');
        $oldest = now()->subMinutes((int) config('wxnotify.place_files.live_max_age_minutes'));

        Location::query()
            ->where('user_id', $user->id)
            ->where('type', LocationType::Mobile->value)
            ->whereNotNull('lat')
            ->whereNotNull('lng')
            ->where('mobile_position_fixed_at', '>=', $oldest)
            ->orderBy('id')
            ->get()
            ->reject(fn (Location $location): bool => $location->hasMissingDevice())
            ->each(fn (Location $location) => $file->marker(
                (float) $location->lat,
                (float) $location->lng,
                (string) $location->label,
                $location->label.' '.$location->mobile_position_fixed_at->setTimezone($timezone)->format('g:i A T'),
            ));

        return $file->render();
    }
}
