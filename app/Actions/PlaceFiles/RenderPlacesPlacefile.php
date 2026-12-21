<?php

namespace App\Actions\PlaceFiles;

use App\Enums\LocationType;
use App\Models\Location;
use App\Models\User;

/**
 * The subscriber's saved places (stationary locations only) as markers, with the address in the hover text.
 * Phones and Traccar devices are not here: they are the Live file, behind their own link.
 */
class RenderPlacesPlacefile
{
    private const REFRESH_SECONDS = 600;

    public function __invoke(User $user): string
    {
        $file = new PlacefileWriter('WxNotify Places', self::REFRESH_SECONDS);

        Location::query()
            ->where('user_id', $user->id)
            ->where('type', LocationType::Stationary->value)
            ->whereNotNull('lat')
            ->whereNotNull('lng')
            ->orderBy('id')
            ->get(['id', 'label', 'address', 'lat', 'lng'])
            ->each(fn (Location $place) => $file->marker(
                (float) $place->lat,
                (float) $place->lng,
                (string) $place->label,
                trim($place->label.($place->address === null || $place->address === '' ? '' : ' - '.$place->address)),
            ));

        return $file->render();
    }
}
