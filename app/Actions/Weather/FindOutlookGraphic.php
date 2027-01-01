<?php

namespace App\Actions\Weather;

use App\Models\OutlookGraphic;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * SPC's graphic for one outlook text, or null while SPC's picture is not provably that text's: the map data's
 * valid period must be the text's `Valid` line, and the image must not be older than the issuance.
 */
class FindOutlookGraphic
{
    /** The map files giving the start and the end of each graphic's valid period. */
    private const MAPS = [
        'day1' => ['day1otlk_cat', 'day1otlk_cat'],
        'day2' => ['day2otlk_cat', 'day2otlk_cat'],
        'day3' => ['day3otlk_cat', 'day3otlk_cat'],
        'day48' => ['day4otlk_prob', 'day8otlk_prob'],
    ];

    /** SPC may post a picture a little before the text's header time. */
    private const EARLY_MINUTES = 10;

    public function __construct(private GetSpcOutlookGraphic $graphic) {}

    /**
     * @return array{bytes: string, mime: string}|null
     */
    public function __invoke(OutlookGraphic $wanted): ?array
    {
        if (preg_match('/^\s*VALID\s+(\d{6})Z\s*-\s*(\d{6})Z/mi', (string) $wanted->ingestedProduct->text, $valid) !== 1) {
            return null;
        }

        [$startMap, $endMap] = self::MAPS[$wanted->key];

        if (! $this->periodMatches($startMap, 'VALID', $valid[1]) || ! $this->periodMatches($endMap, 'EXPIRE', $valid[2])) {
            return null;
        }

        $image = $this->graphic->fresh($wanted->key);

        if ($image === null || $image['modified_at']->lessThan($wanted->issued_at->copy()->subMinutes(self::EARLY_MINUTES))) {
            return null;
        }

        return ['bytes' => $image['bytes'], 'mime' => $image['mime']];
    }

    /**
     * A map with no shapes carries no times, so there is nothing to compare; a map that cannot be read is no match.
     * The map's times are YYYYMMDDHHMM; the text's are DDHHMM.
     */
    private function periodMatches(string $map, string $property, string $expected): bool
    {
        try {
            $response = Http::withHeaders(['User-Agent' => sprintf('(%s, %s)', config('app.name'), config('app.url'))])
                ->timeout(5)
                ->withOptions(['allow_redirects' => false])
                ->get("https://www.spc.noaa.gov/products/outlook/{$map}.nolyr.geojson");

            $features = $response->status() === 200 ? $response->json('features') : null;
        } catch (Throwable $e) {
            Log::warning('SPC outlook map fetch failed with an error', ['exception' => $e::class]);

            return false;
        }

        if (! is_array($features)) {
            return false;
        }

        $time = data_get($features, "0.properties.{$property}");

        return $features === [] || (is_string($time) && substr($time, 6, 6) === $expected);
    }
}
