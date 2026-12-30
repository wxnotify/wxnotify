<?php

namespace App\Actions\Locations;

use App\Settings\SecretSettings;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/**
 * The one place that talks to Geocodio, tried before Nominatim when the owner has entered a key.
 * The key goes in a header, never the URL. Log messages are static: the key, the query, the
 * coordinates and exception messages are never logged.
 */
class GeocodioRequest
{
    public const RATE_LIMIT_KEY = 'geocodio-lookup';

    /** Under Geocodio's 1,000 a minute. */
    private const PER_MINUTE = 900;

    /** Matches that only found a town or larger: the address itself was not found. */
    private const VAGUE = ['place', 'county', 'state', 'nearest_place'];

    private const LABEL_MAX_LENGTH = 255;

    public function configured(): bool
    {
        return $this->key() !== null;
    }

    /**
     * @param  'geocode'|'reverse'  $path
     * @param  array<string, scalar>  $query
     * @return list<array{label: string, lat: float, lng: float}>|null the usable matches, or null when
     *                                                                 Geocodio has none or could not be asked
     */
    public function __invoke(string $path, array $query, string $label): ?array
    {
        $key = $this->key();

        if ($key === null || ! RateLimiter::attempt(self::RATE_LIMIT_KEY, self::PER_MINUTE, fn (): bool => true)) {
            return null;
        }

        try {
            $response = Http::withToken($key)
                ->acceptJson()
                ->timeout(5)
                ->connectTimeout(3)
                ->withOptions(['allow_redirects' => false])
                ->get(rtrim((string) config('services.geocodio.url'), '/')."/{$path}", $query);
        } catch (Throwable) {
            Log::warning("{$label} request failed");

            return null;
        }

        if (! $response->successful()) {
            Log::warning("{$label} returned an error", ['status' => $response->status()]);

            return null;
        }

        $results = $response->json('results');

        if (! is_array($results)) {
            Log::warning("{$label} returned an unreadable response");

            return null;
        }

        $places = collect($results)
            ->map(fn (mixed $result): ?array => $this->place($result))
            ->filter()
            ->values()
            ->all();

        return $places === [] ? null : $places;
    }

    private function key(): ?string
    {
        try {
            $key = app(SecretSettings::class)->geocodio_api_key;
        } catch (Throwable) {
            return null;
        }

        return filled($key) ? $key : null;
    }

    /**
     * @return array{label: string, lat: float, lng: float}|null
     */
    private function place(mixed $result): ?array
    {
        $address = data_get($result, 'formatted_address');
        $lat = data_get($result, 'location.lat');
        $lng = data_get($result, 'location.lng');

        if (! is_string($address) || trim($address) === '' || ! is_numeric($lat) || ! is_numeric($lng) || in_array(data_get($result, 'accuracy_type'), self::VAGUE, true)) {
            return null;
        }

        if (abs((float) $lat) > 90 || abs((float) $lng) > 180) {
            return null;
        }

        return ['label' => mb_substr(trim($address), 0, self::LABEL_MAX_LENGTH), 'lat' => (float) $lat, 'lng' => (float) $lng];
    }
}
