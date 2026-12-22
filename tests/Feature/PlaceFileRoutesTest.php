<?php

use App\Actions\PlaceFiles\ManagePlaceFileLinks;
use App\Enums\PlaceFileKind;
use App\Models\Location;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

beforeEach(function () {
    Cache::flush();
    RateLimiter::clear('place-files-bad:127.0.0.1');
    Http::fake(['www.spc.noaa.gov/*' => Http::response('', 500)]);
});

dataset('public place files', ['spc-day1', 'spc-day2', 'spc-day3', 'spc-day48', 'spc-md', 'spc-watches']);

test('each public place file answers without a login, as cacheable plain text', function (string $name) {
    $response = $this->get("/place-files/{$name}.txt")->assertOk();

    expect($response->headers->get('Content-Type'))->toBe('text/plain; charset=utf-8')
        ->and($response->headers->get('Cache-Control'))->toContain('public')->toContain('max-age=60')->toContain('s-maxage=120')
        ->and($response->getContent())->toStartWith('Title: WxNotify');
})->with('public place files');

test('an unknown public name is not found', function () {
    $this->get('/place-files/spc-day9.txt')->assertNotFound();
});

test('the rendered public file is reused for a minute without asking SPC again', function () {
    $this->get('/place-files/spc-day1.txt')->assertOk();
    $asked = count(Http::recorded());

    $this->get('/place-files/spc-day1.txt')->assertOk();

    expect(count(Http::recorded()))->toBe($asked);
});

test('a private file answers its owner with private headers and no cookies', function () {
    $user = User::factory()->create();
    Location::factory()->for($user)->create(['label' => 'Home']);
    $token = app(ManagePlaceFileLinks::class)->issue($user, PlaceFileKind::Places);

    $response = $this->get("/place-files/me/{$token}/places.txt")->assertOk();

    expect($response->getContent())->toContain('"Home"')
        ->and($response->headers->get('Cache-Control'))->toContain('private')->toContain('no-store')
        ->and($response->headers->get('X-Robots-Tag'))->toBe('noindex')
        ->and($response->headers->get('Referrer-Policy'))->toBe('no-referrer')
        ->and($response->headers->get('Content-Type'))->toBe('text/plain; charset=utf-8')
        ->and($response->headers->getCookies())->toBe([]);
});

test('the Live link serves the Live file', function () {
    $user = User::factory()->create();
    $token = app(ManagePlaceFileLinks::class)->issue($user, PlaceFileKind::Live);

    $this->get("/place-files/me/{$token}/live.txt")->assertOk()->assertSee('Title: WxNotify Live Position', false);
});

test('a wrong kind, an old, a revoked, a turned-off and an unknown token all give the same empty 404', function () {
    $user = User::factory()->create();
    $manage = app(ManagePlaceFileLinks::class);
    $places = $manage->issue($user, PlaceFileKind::Places);
    $old = $manage->issue($user, PlaceFileKind::Live);
    $live = $manage->issue($user, PlaceFileKind::Live);
    $other = User::factory()->create();
    $revokedToken = $manage->issue($other, PlaceFileKind::Live);
    $manage->revoke($other, PlaceFileKind::Live);

    $bodies = collect([
        "/place-files/me/{$places}/live.txt",
        "/place-files/me/{$live}/places.txt",
        "/place-files/me/{$old}/live.txt",
        "/place-files/me/{$revokedToken}/live.txt",
        '/place-files/me/'.str_repeat('z', 40).'/places.txt',
    ])->map(function (string $url): string {
        $response = test()->get($url)->assertNotFound();

        return $response->getContent().'|'.$response->headers->get('Cache-Control');
    });

    expect($bodies->unique())->toHaveCount(1);
});

test('repeated bad tokens from one address are throttled', function () {
    foreach (range(1, 20) as $attempt) {
        $this->get('/place-files/me/'.str_repeat((string) ($attempt % 9), 40).'/places.txt')->assertNotFound();
    }

    $this->get('/place-files/me/'.str_repeat('q', 40).'/places.txt')->assertStatus(429);
});

test('a token never reaches the log', function () {
    Log::spy();
    $user = User::factory()->create();
    $token = app(ManagePlaceFileLinks::class)->issue($user, PlaceFileKind::Places);

    $this->get("/place-files/me/{$token}/places.txt")->assertOk();
    $this->get('/place-files/me/'.strrev($token).'/places.txt')->assertNotFound();

    Log::shouldNotHaveReceived('info', fn ($message, $context = []) => str_contains(json_encode([$message, $context]), $token));
    expect(true)->toBeTrue();
});

test('the listing page needs no login and shows the six public links but nothing private', function () {
    $user = User::factory()->create();
    $token = app(ManagePlaceFileLinks::class)->issue($user, PlaceFileKind::Places);

    $response = $this->get('/place-files')->assertOk();

    foreach (['spc-day1', 'spc-day2', 'spc-day3', 'spc-day48', 'spc-md', 'spc-watches'] as $name) {
        $response->assertSee("/place-files/{$name}.txt", false);
    }

    $response->assertDontSee($token, false)->assertDontSee('/place-files/me/', false);
});

test('a valid link keeps working after the address has used up its bad-token allowance', function () {
    $user = User::factory()->create();
    $token = app(ManagePlaceFileLinks::class)->issue($user, PlaceFileKind::Places);

    foreach (range(1, 20) as $attempt) {
        $this->get('/place-files/me/'.str_repeat((string) ($attempt % 9), 40).'/places.txt')->assertNotFound();
    }

    $this->get("/place-files/me/{$token}/places.txt")->assertOk();
    $this->get('/place-files/me/'.str_repeat('q', 40).'/places.txt')->assertStatus(429);
});

test('the listing page links to the three radar programs\' websites', function () {
    $this->get('/place-files')->assertOk()
        ->assertSee('href="https://www.grlevelx.com/gr2analyst/"', false)
        ->assertSee('href="https://www.grlevelx.com/grlevel3/"', false)
        ->assertSee('href="https://supercell-wx.readthedocs.io/"', false);
});
