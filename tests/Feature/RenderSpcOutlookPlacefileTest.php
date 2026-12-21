<?php

use App\Actions\PlaceFiles\RenderSpcOutlookPlacefile;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * @param  list<string>  $labels
 */
function placeSpcCollection(array $labels): string
{
    return json_encode([
        'type' => 'FeatureCollection',
        'features' => array_map(fn (string $label): array => [
            'type' => 'Feature',
            'geometry' => ['type' => 'MultiPolygon', 'coordinates' => [[[[-97.5, 35.5], [-96.5, 35.5], [-96.5, 36.5], [-97.5, 35.5]]]]],
            'properties' => ['LABEL' => $label, 'LABEL2' => 'x', 'ISSUE_ISO' => '2026-10-31T13:00:00Z', 'VALID_ISO' => '2026-10-31T12:00:00Z', 'EXPIRE_ISO' => '2026-11-01T12:00:00Z'],
        ], $labels),
    ]);
}

/**
 * @return array<string, mixed>
 */
function placeSpcFiles(): array
{
    $base = 'www.spc.noaa.gov/products/outlook/';
    $files = [];

    foreach ([1, 2] as $day) {
        $files["{$base}day{$day}otlk_cat.nolyr.geojson"] = Http::response(placeSpcCollection($day === 1 ? ['TSTM', 'ENH'] : ['SLGT']));
        $files["{$base}day{$day}otlk_torn.nolyr.geojson"] = Http::response(placeSpcCollection(['0.05']));
        $files["{$base}day{$day}otlk_hail.nolyr.geojson"] = Http::response(placeSpcCollection(['0.15']));
        $files["{$base}day{$day}otlk_wind.nolyr.geojson"] = Http::response(placeSpcCollection(['0.30']));
    }

    $files["{$base}day3otlk_cat.nolyr.geojson"] = Http::response(placeSpcCollection(['MRGL']));
    $files["{$base}day3otlk_prob.nolyr.geojson"] = Http::response(placeSpcCollection(['0.05']));

    foreach ([4, 5, 6, 7, 8] as $day) {
        $files["{$base}day{$day}otlk_prob.nolyr.geojson"] = Http::response(placeSpcCollection(['0.15']));
    }

    return $files;
}

beforeEach(function () {
    Cache::flush();
    $this->travelTo(CarbonImmutable::parse('2026-10-31T14:00:00Z'));
});

test('Day 1 draws the categorical outlook in the SPC colours and not the hazard layers', function () {
    Http::fake(placeSpcFiles());

    $text = app(RenderSpcOutlookPlacefile::class)('spc-day1');

    expect($text)->toStartWith("Title: WxNotify SPC Convective Outlook Day 1\nRefreshSeconds: 300\n")
        ->and($text)->toContain('230, 179, 102, ')
        ->and($text)->toContain('193, 233, 193, ')
        ->and($text)->toContain('Enhanced')
        ->and($text)->not->toContain('Tornado')
        ->and(substr_count($text, "Polygon:\n"))->toBe(2);
});

test('Days 2 and 3 each draw their own categorical layer', function () {
    Http::fake(placeSpcFiles());

    expect(app(RenderSpcOutlookPlacefile::class)('spc-day2'))->toContain('Title: WxNotify SPC Convective Outlook Day 2')->toContain('Slight')
        ->and(app(RenderSpcOutlookPlacefile::class)('spc-day3'))->toContain('Title: WxNotify SPC Convective Outlook Day 3')->toContain('Marginal');
});

test('Days 4-8 draw each day\'s probability area and name the day and chance', function () {
    Http::fake(placeSpcFiles());

    $text = app(RenderSpcOutlookPlacefile::class)('spc-day48');

    expect($text)->toContain('Title: WxNotify SPC Convective Outlook Days 4-8')
        ->and(substr_count($text, "Polygon:\n"))->toBe(5)
        ->and($text)->toContain('Day 4: 15%')->toContain('Day 8: 15%');
});

test('an unavailable day is noted and the others still draw', function () {
    $files = placeSpcFiles();
    $files['www.spc.noaa.gov/products/outlook/day6otlk_prob.nolyr.geojson'] = Http::response('', 500);
    Http::fake($files);

    $text = app(RenderSpcOutlookPlacefile::class)('spc-day48');

    expect($text)->toContain('; Day 6 unavailable')->and(substr_count($text, "Polygon:\n"))->toBe(4);
});

test('when SPC cannot be reached the file is still valid and says the data is unavailable', function () {
    Http::fake(['www.spc.noaa.gov/*' => Http::response('', 500)]);

    $text = app(RenderSpcOutlookPlacefile::class)('spc-day1');

    expect($text)->toStartWith("Title: WxNotify SPC Convective Outlook Day 1\nRefreshSeconds: 300\n")
        ->and($text)->toContain('; Outlook data is unavailable right now')
        ->and($text)->not->toContain('Polygon:');
});

test('a quiet day is a valid file with no unavailable note', function () {
    $files = placeSpcFiles();
    $files['www.spc.noaa.gov/products/outlook/day1otlk_cat.nolyr.geojson'] = Http::response(placeSpcCollection([]));
    Http::fake($files);

    $text = app(RenderSpcOutlookPlacefile::class)('spc-day1');

    expect($text)->not->toContain('unavailable')->and($text)->not->toContain('Polygon:');
});

test('an unknown name is refused', function () {
    app(RenderSpcOutlookPlacefile::class)('spc-day9');
})->throws(InvalidArgumentException::class);
