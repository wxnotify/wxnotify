<?php

namespace App\Support\Filament;

use Fahiem\FilamentPinpoint\Pinpoint;

/**
 * The location map picker with its lookups sent to this application instead of from the browser
 * to Nominatim, so they use the same geocoder as the app (Geocodio first, when a key is set).
 */
class AddressPinpoint extends Pinpoint
{
    public function getView(): string
    {
        return 'filament.forms.address-pinpoint';
    }

    public function getNominatimUrl(): string
    {
        return url('/dashboard-geocoder');
    }
}
