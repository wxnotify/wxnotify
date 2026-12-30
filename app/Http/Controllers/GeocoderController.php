<?php

namespace App\Http\Controllers;

use App\Actions\Locations\ReverseGeocodeCoordinates;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Sleep;

/**
 * The dashboard map picker's pin-to-address lookup, answering in the shape its script reads:
 * `display_name` fills the address in. The script keeps the previous address when it gets
 * anything else, which would save it against the moved pin, so every lookup that finds nothing
 * (none there, busy, failed or over the limit) answers with an empty one. Coordinates are not
 * logged or stored.
 */
class GeocoderController extends Controller
{
    private const PER_MINUTE = 60;

    private const THROTTLED_RETRIES = 2;

    public function reverse(Request $request, ReverseGeocodeCoordinates $reverse): JsonResponse
    {
        $validator = Validator::make($request->query(), [
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lon' => ['required', 'numeric', 'between:-180,180'],
        ]);

        if ($validator->fails()) {
            return response()->json(['error' => 'invalid'], 422);
        }

        if (! RateLimiter::attempt('web-pin-lookup:'.$request->user()->id, self::PER_MINUTE, fn (): bool => true)) {
            return response()->json(['display_name' => '']);
        }

        $lat = (float) $request->query('lat');
        $lng = (float) $request->query('lon');
        $result = $reverse($lat, $lng);

        // Nominatim's one request a second is shared app-wide, so two quick pin moves collide.
        for ($retry = 0; $result['status'] === 'throttled' && $retry < self::THROTTLED_RETRIES; $retry++) {
            Sleep::for(1)->second();
            $result = $reverse($lat, $lng);
        }

        return response()->json(['display_name' => $result['address'] ?? '']);
    }
}
