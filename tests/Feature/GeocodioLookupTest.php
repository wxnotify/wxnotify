<?php

use App\Actions\Locations\ReverseGeocodeCoordinates;
use App\Actions\Locations\SearchPlaces;
use App\Settings\SecretSettings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

beforeEach(function () {
    Http::preventStrayRequests();
    Cache::flush();
    RateLimiter::clear(ReverseGeocodeCoordinates::RATE_LIMIT_KEY);
    RateLimiter::clear('geocodio-lookup');
    config(['filament-pinpoint.leaflet.nominatim_url' => 'https://nominatim.example.test']);
});

function useGeocodioKey(): void
{
    $secrets = app(SecretSettings::class);
    $secrets->geocodio_api_key = 'test-key';
    $secrets->save();
}

function geocodioResult(string $type = 'rooftop', string $address = '1 Main St, Norman, OK 73069'): array
{
    return ['formatted_address' => $address, 'location' => ['lat' => 35.2, 'lng' => -97.4], 'accuracy' => 1, 'accuracy_type' => $type];
}

function nominatimPlace(): array
{
    return ['display_name' => 'Nominatim Place', 'lat' => '36.1', 'lon' => '-96.2'];
}

test('with a key, a search asks Geocodio with a bearer header and not Nominatim', function () {
    useGeocodioKey();
    Http::fake(['api.geocod.io/*' => Http::response(['results' => [geocodioResult()]])]);

    $result = app(SearchPlaces::class)('1 Main Street Norman');

    expect($result)->toBe(['status' => 'found', 'places' => [['label' => '1 Main St, Norman, OK 73069', 'lat' => 35.2, 'lng' => -97.4]]]);
    Http::assertSentCount(1);
    Http::assertSent(function ($request) {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

        return str_starts_with($request->url(), 'https://api.geocod.io/v2.2/geocode?')
            && $query === ['q' => '1 Main Street Norman', 'limit' => '5']
            && $request->header('Authorization') === ['Bearer test-key'];
    });
});

test('an error, no result or only vague matches falls back to Nominatim', function (array $body, int $status) {
    useGeocodioKey();
    Http::fake([
        'api.geocod.io/*' => Http::response($body, $status),
        'nominatim.example.test/*' => Http::response([nominatimPlace()]),
    ]);

    $result = app(SearchPlaces::class)('Norman City Hall');

    expect($result['places'])->toBe([['label' => 'Nominatim Place', 'lat' => 36.1, 'lng' => -96.2]]);
    Http::assertSentCount(2);
})->with([
    'bad or over-limit key' => [['error' => 'x'], 403],
    'invalid input' => [['error' => 'x'], 422],
    'rate limited' => [['error' => 'x'], 429],
    'server error' => [[], 500],
    'unreadable' => [['nope' => true], 200],
    'no result' => [['results' => []], 200],
    'only a city' => [['results' => [['formatted_address' => 'Norman, OK', 'location' => ['lat' => 35, 'lng' => -97], 'accuracy_type' => 'place']]], 200],
]);

test('vague matches are dropped from a mixed answer', function () {
    useGeocodioKey();
    Http::fake(['api.geocod.io/*' => Http::response(['results' => [
        geocodioResult(),
        geocodioResult('county', 'Cleveland County, OK'),
        geocodioResult('state', 'Oklahoma'),
    ]])]);

    expect(app(SearchPlaces::class)('1 Main Street')['places'])->toHaveCount(1);
});

test('without a key only Nominatim is asked', function () {
    Http::fake(['nominatim.example.test/*' => Http::response([nominatimPlace()])]);

    app(SearchPlaces::class)('Norman');

    Http::assertSentCount(1);
});

test('a reverse lookup uses the Geocodio address', function () {
    useGeocodioKey();
    Http::fake(['api.geocod.io/*' => Http::response(['results' => [geocodioResult()]])]);

    expect(app(ReverseGeocodeCoordinates::class)(35.2, -97.4))->toBe(['status' => 'found', 'address' => '1 Main St, Norman, OK 73069']);
    Http::assertSent(fn ($request) => str_starts_with($request->url(), 'https://api.geocod.io/v2.2/reverse?')
        && str_contains(urldecode($request->url()), 'q=35.2,-97.4'));
    Http::assertSentCount(1);
});

test('a reverse lookup falls back to Nominatim on a vague match', function () {
    useGeocodioKey();
    Http::fake([
        'api.geocod.io/*' => Http::response(['results' => [geocodioResult('nearest_place', 'Norman, OK')]]),
        'nominatim.example.test/*' => Http::response(['display_name' => 'Nominatim Road']),
    ]);

    expect(app(ReverseGeocodeCoordinates::class)(35.2, -97.4)['address'])->toBe('Nominatim Road');
});

test('a Geocodio lookup does not spend the Nominatim budget', function () {
    useGeocodioKey();
    Http::fake(['api.geocod.io/*' => Http::response(['results' => [geocodioResult()]])]);

    app(SearchPlaces::class)('1 Main Street');

    expect(RateLimiter::attempts(ReverseGeocodeCoordinates::RATE_LIMIT_KEY))->toBe(0);
});

test('adding a key does not serve the cached Nominatim answer', function () {
    Http::fake([
        'nominatim.example.test/*' => Http::response([nominatimPlace()]),
        'api.geocod.io/*' => Http::response(['results' => [geocodioResult()]]),
    ]);
    app(SearchPlaces::class)('1 Main Street');

    useGeocodioKey();
    RateLimiter::clear(ReverseGeocodeCoordinates::RATE_LIMIT_KEY);

    expect(app(SearchPlaces::class)('1 Main Street')['places'][0]['label'])->toBe('1 Main St, Norman, OK 73069');
});

test('nothing about the query, position or key is logged', function () {
    useGeocodioKey();
    Log::spy();
    Http::fake([
        'api.geocod.io/*' => Http::response(['error' => 'secret query echoed'], 403),
        'nominatim.example.test/*' => Http::response([nominatimPlace()]),
    ]);

    app(SearchPlaces::class)('Secret Street');

    Log::shouldHaveReceived('warning')->once()->with('Geocodio lookup returned an error', ['status' => 403]);
});
