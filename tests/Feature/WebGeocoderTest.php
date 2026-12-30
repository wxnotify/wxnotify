<?php

use App\Actions\Locations\ReverseGeocodeCoordinates;
use App\Filament\Dashboard\Resources\Locations\Pages\CreateLocation;
use App\Filament\Dashboard\Resources\Locations\Pages\EditLocation;
use App\Models\Location;
use App\Models\User;
use App\Support\Filament\AddressPinpoint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Sleep;

use function Pest\Livewire\livewire;

beforeEach(function () {
    Http::preventStrayRequests();
    Cache::flush();
    RateLimiter::clear(ReverseGeocodeCoordinates::RATE_LIMIT_KEY);
    config(['filament-pinpoint.leaflet.nominatim_url' => 'https://nominatim.example.test']);
    $this->user = User::factory()->create();
});

test('the reverse route answers in the shape the map picker reads', function (array $body, int $status, array $expected) {
    Http::fake(['nominatim.example.test/*' => Http::response($body, $status)]);

    $this->actingAs($this->user)->get('/dashboard-geocoder/reverse?lat=35.2&lon=-97.4')
        ->assertOk()
        ->assertExactJson($expected);
})->with([
    'found' => [['display_name' => '1 Main Street'], 200, ['display_name' => '1 Main Street']],
    'nothing there' => [['error' => 'Unable to geocode'], 200, ['display_name' => '']],
    'geocoder down' => [[], 500, ['display_name' => '']],
]);

test('a throttled pin lookup is tried again', function () {
    Http::fake(['nominatim.example.test/*' => Http::response(['display_name' => '2 Main Street'])]);
    RateLimiter::hit(ReverseGeocodeCoordinates::RATE_LIMIT_KEY);
    Sleep::fake();
    Sleep::whenFakingSleep(fn () => RateLimiter::clear(ReverseGeocodeCoordinates::RATE_LIMIT_KEY));

    $this->actingAs($this->user)->get('/dashboard-geocoder/reverse?lat=35.2&lon=-97.4')
        ->assertExactJson(['display_name' => '2 Main Street']);
});

test('a pin that cannot be looked up clears the address rather than keep the old one', function (string $key, int $hits) {
    Sleep::fake();
    foreach (range(1, $hits) as $hit) {
        RateLimiter::hit(str_replace('USER', (string) $this->user->id, $key));
    }

    $this->actingAs($this->user)->get('/dashboard-geocoder/reverse?lat=35.2&lon=-97.4')
        ->assertOk()
        ->assertExactJson(['display_name' => '']);

    Http::assertNothingSent();
})->with([
    'geocoder still busy' => [ReverseGeocodeCoordinates::RATE_LIMIT_KEY, 1],
    'subscriber over the limit' => ['web-pin-lookup:USER', 60],
]);

test('the reverse route refuses a visitor who is not signed in and sends nothing', function () {
    $this->get('/dashboard-geocoder/reverse?lat=35.2&lon=-97.4')->assertRedirect(route('filament.dashboard.auth.login'));

    Http::assertNothingSent();
});

test('the reverse route rejects coordinates out of range', function (string $query) {
    $this->actingAs($this->user)->get("/dashboard-geocoder/reverse?{$query}")->assertStatus(422);

    Http::assertNothingSent();
})->with(['lat=91&lon=0', 'lat=0&lon=181', 'lat=abc&lon=0', 'lat=1']);

test('the location form picker asks the server, not Nominatim', function () {
    $this->actingAs($this->user);

    livewire(CreateLocation::class)->assertFormFieldExists(
        'coordinates',
        fn (AddressPinpoint $field): bool => $field->getNominatimUrl() === url('/dashboard-geocoder') && ! $field->isSearchable(),
    );
});

test('an edited address is saved without moving the pin', function () {
    $this->actingAs($this->user);
    $location = Location::factory()->for($this->user)->create(['lat' => 35.2, 'lng' => -97.4, 'address' => '1 Main Street', 'timezone' => 'America/Chicago']);

    livewire(EditLocation::class, ['record' => $location->getRouteKey()])
        ->fillForm(['address' => '1 Main Street, Unit 2'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($location->fresh())->address->toBe('1 Main Street, Unit 2')
        ->and((float) $location->fresh()->lat)->toBe(35.2)
        ->and((float) $location->fresh()->lng)->toBe(-97.4);
});
