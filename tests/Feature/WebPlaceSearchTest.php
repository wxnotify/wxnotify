<?php

use App\Actions\Locations\ReverseGeocodeCoordinates;
use App\Filament\Dashboard\Resources\Locations\Pages\CreateLocation;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;

use function Pest\Livewire\livewire;

beforeEach(function () {
    Http::preventStrayRequests();
    Cache::flush();
    RateLimiter::clear(ReverseGeocodeCoordinates::RATE_LIMIT_KEY);
    config(['filament-pinpoint.leaflet.nominatim_url' => 'https://nominatim.example.test']);
    $this->actingAs(User::factory()->create());
});

function searchButton(): TestAction
{
    return TestAction::make('searchPlaces')->schemaComponent('place_search');
}

test('pressing Search lists the matches and choosing one fills the address and pin', function () {
    DB::table('us_states')->insert([
        'state' => 'NY', 'name' => 'New York', 'fips' => '36', 'lon' => -73.5, 'lat' => 42.5,
        'boundary' => DB::raw("ST_SetSRID(ST_Multi(ST_GeomFromText('POLYGON((-74 42, -73 42, -73 43, -74 43, -74 42))')), 4269)"),
        'created_at' => now(), 'updated_at' => now(),
    ]);
    Http::fake(['nominatim.example.test/*' => Http::response([
        ['display_name' => '1 Main Street, Norman', 'lat' => '35.2226', 'lon' => '-97.4395'],
        ['display_name' => '1 Main Street, Albany', 'lat' => '42.5', 'lon' => '-73.5'],
    ])]);

    livewire(CreateLocation::class)
        ->fillForm(['place_search' => '1 Main Street'])
        ->callAction(searchButton())
        ->assertSee('1 Main Street, Norman')
        ->assertSee('1 Main Street, Albany')
        ->set('data.place_choice', 1)
        ->assertFormSet(['address' => '1 Main Street, Albany', 'lat' => 42.5, 'lng' => -73.5, 'timezone' => 'America/New_York', 'place_choice' => null])
        ->assertDispatched('pinpoint-address-chosen', lat: 42.5, lng: -73.5)
        ->assertDontSee('1 Main Street, Norman');
});

test('typing in the search field sends nothing', function () {
    livewire(CreateLocation::class)->fillForm(['place_search' => '1 Main Street']);

    Http::assertNothingSent();
});

test('a search that cannot be answered says why', function (string $query, int $status, string $message) {
    Http::fake(['nominatim.example.test/*' => Http::response([], $status)]);

    livewire(CreateLocation::class)
        ->fillForm(['place_search' => $query])
        ->callAction(searchButton())
        ->assertNotified($message);
})->with([
    'too short' => ['ab', 200, 'Type at least three characters to search.'],
    'no match' => ['nowhere at all', 200, 'No places found. Try a fuller address.'],
    'geocoder down' => ['1 Main Street', 500, 'Search is busy or unavailable. Try again in a moment.'],
]);

test('searches are limited per subscriber', function () {
    foreach (range(1, 10) as $i) {
        RateLimiter::hit('web-place-search:'.auth()->id());
    }

    livewire(CreateLocation::class)
        ->fillForm(['place_search' => '1 Main Street'])
        ->callAction(searchButton())
        ->assertNotified('Search is busy or unavailable. Try again in a moment.');

    Http::assertNothingSent();
});
