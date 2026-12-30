<?php

namespace App\Http\Controllers;

use App\Actions\Locations\ReverseGeocodeCoordinates;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * The dashboard map picker's pin-to-address lookup, answering in the shape its script reads:
 * `display_name` to fill the address in, `error` to leave the form alone. Coordinates are not
 * logged or stored.
 */
class GeocoderController extends Controller
{
    public function reverse(Request $request, ReverseGeocodeCoordinates $reverse): JsonResponse
    {
        $validator = Validator::make($request->query(), [
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lon' => ['required', 'numeric', 'between:-180,180'],
        ]);

        if ($validator->fails()) {
            return response()->json(['error' => 'invalid'], 422);
        }

        $result = $reverse((float) $request->query('lat'), (float) $request->query('lon'));

        return response()->json(match ($result['status']) {
            'found' => ['display_name' => $result['address']],
            'none' => ['display_name' => ''],
            default => ['error' => 'unavailable'],
        });
    }
}
