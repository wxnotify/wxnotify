<?php

namespace App\Actions\Weather;

use App\Models\OutlookGraphic;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * SPC's graphic for one outlook text, or null while SPC's picture is not provably that text's: the map data's
 * valid period must be the text's `Valid` line, the image must not be older than the issuance, and the Day 2
 * to 8 map data must carry the same issue time. A correction keeps the valid period, so the last two are what
 * keep the withdrawn picture off the corrected text.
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

        // Day 1's map gives its valid time as its issue time, so only the later days can be checked by it.
        $issued = $wanted->key === 'day1' ? [] : ['ISSUE' => $wanted->issued_at->utc()->format('dHi')];

        $expected = [$startMap => ['VALID' => $valid[1], ...$issued]];
        $expected[$endMap]['EXPIRE'] = $valid[2];

        foreach ($expected as $map => $times) {
            if (! $this->mapMatches($map, $times)) {
                return null;
            }
        }

        $image = $this->graphic->fresh($wanted->key);

        if ($image === null || $image['modified_at']->lessThan($wanted->issued_at)) {
            return null;
        }

        return ['bytes' => $image['bytes'], 'mime' => $image['mime']];
    }

    /**
     * A map with no shapes carries no times, so there is nothing to compare; a map that cannot be read is no match.
     * The map's times are YYYYMMDDHHMM; the text's are DDHHMM.
     *
     * @param  array<string, string>  $expected  map property => DDHHMM
     */
    private function mapMatches(string $map, array $expected): bool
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

        if ($features === []) {
            return true;
        }

        foreach ($expected as $property => $ddhhmm) {
            $time = data_get($features, "0.properties.{$property}");

            if (! is_string($time) || substr($time, 6, 6) !== $ddhhmm) {
                return false;
            }
        }

        return true;
    }
}
