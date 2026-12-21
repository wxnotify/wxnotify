<?php

use App\Actions\PlaceFiles\RenderLivePlacefile;
use App\Actions\PlaceFiles\RenderPlacesPlacefile;
use App\Models\Location;
use App\Models\User;

beforeEach(function () {
    $this->travelTo('2026-12-21 18:00:00');
    $this->user = User::factory()->create(['timezone' => 'America/Chicago']);
});

function placePhone(User $user, string $label, int $minutesOld, float $lat = 35.5, float $lng = -97.5): Location
{
    $token = $user->createToken('Phone '.$label, ['app'])->accessToken;

    return Location::factory()->for($user)->mobileApp($token)->create([
        'label' => $label, 'lat' => $lat, 'lng' => $lng, 'mobile_position_fixed_at' => now()->subMinutes($minutesOld),
    ]);
}

test('the Places file lists the subscriber\'s stationary places with the address in the hover', function () {
    Location::factory()->for($this->user)->create(['label' => 'Home', 'address' => '123 Main St', 'lat' => 35.2, 'lng' => -97.4]);

    $text = app(RenderPlacesPlacefile::class)($this->user);

    expect($text)->toStartWith("Title: WxNotify Places\nRefreshSeconds: 600\n")
        ->and($text)->toContain('Text: 35.20000, -97.40000, 1, "Home", "Home - 123 Main St"');
});

test('the Places file has no mobile location and nothing of another subscriber', function () {
    placePhone($this->user, 'My phone', 5);
    Location::factory()->for(User::factory())->create(['label' => 'Stranger home']);

    $text = app(RenderPlacesPlacefile::class)($this->user);

    expect($text)->not->toContain('My phone')->and($text)->not->toContain('Stranger home')->and($text)->not->toContain('Text:');
});

test('a place label with a newline cannot add a directive', function () {
    Location::factory()->for($this->user)->create(['label' => "Home\nEnd:\nTitle: x", 'address' => null]);

    $lines = explode("\n", app(RenderPlacesPlacefile::class)($this->user));

    expect(array_filter($lines, fn (string $line): bool => $line === 'End:' || (str_starts_with($line, 'Title:') && $line !== 'Title: WxNotify Places')))->toBe([]);
});

test('the Live file lists a recent phone and Traccar fix with the label and the fix time in the subscriber\'s timezone', function () {
    placePhone($this->user, 'Chase phone', 10, 35.6, -97.6);
    Location::factory()->mobile()->for($this->user)->create([
        'label' => 'Truck', 'lat' => 36.0, 'lng' => -98.0, 'mobile_position_fixed_at' => now()->subMinutes(20),
    ]);

    $text = app(RenderLivePlacefile::class)($this->user);

    expect($text)->toStartWith("Title: WxNotify Live Position\nRefreshSeconds: 60\n")
        ->and($text)->toContain('Text: 35.60000, -97.60000, 1, "Chase phone", "Chase phone 11:50 AM CST"')
        ->and($text)->toContain('"Truck"');
});

test('the Live file leaves out stale, fixless, unlinked, foreign and stationary locations', function () {
    config(['wxnotify.place_files.live_max_age_minutes' => 60]);
    placePhone($this->user, 'Stale phone', 90);
    Location::factory()->for($this->user)->mobileApp()->create(['label' => 'Unlinked phone', 'lat' => 35.0, 'lng' => -97.0, 'mobile_position_fixed_at' => now()->subMinutes(5)]);
    Location::factory()->for($this->user)->mobileApp($this->user->createToken('p', ['app'])->accessToken)->create(['label' => 'No fix phone', 'lat' => null, 'lng' => null, 'mobile_position_fixed_at' => null]);
    placePhone(User::factory()->create(), 'Foreign phone', 5);
    Location::factory()->for($this->user)->create(['label' => 'Home']);

    $text = app(RenderLivePlacefile::class)($this->user);

    expect($text)->not->toContain('Text:');
});

test('with nothing qualifying the Live file is valid and has no markers', function () {
    $text = app(RenderLivePlacefile::class)($this->user);

    expect($text)->toStartWith("Title: WxNotify Live Position\n")->and($text)->not->toContain('Text:');
});

test('a Traccar device the server no longer has is left out of the Live file', function () {
    Location::factory()->mobile()->for($this->user)->create([
        'label' => 'Gone truck', 'lat' => 36.0, 'lng' => -98.0, 'mobile_position_fixed_at' => now()->subMinutes(5), 'traccar_device_missing_at' => now()->subHour(),
    ]);

    expect(app(RenderLivePlacefile::class)($this->user))->not->toContain('Gone truck');
});
