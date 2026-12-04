<?php

use App\Settings\UpdateSettings;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;

function fakeLatestRelease(string $tag = 'v0.0.19', ?string $url = null): void
{
    Http::fake(['api.github.com/*' => Http::response([
        'tag_name' => $tag,
        'html_url' => $url ?? "https://github.com/wxnotify/wxnotify/releases/tag/{$tag}",
    ])]);
}

function storedRelease(): array
{
    $settings = app(UpdateSettings::class)->refresh();

    return [$settings->latest_release_version, $settings->latest_release_url];
}

test('the latest release version and page are stored', function () {
    fakeLatestRelease();

    $this->artisan('releases:check')->assertSuccessful();

    expect(storedRelease())->toBe(['0.0.19', 'https://github.com/wxnotify/wxnotify/releases/tag/v0.0.19']);
});

test('the request names only WxNotify', function () {
    fakeLatestRelease();

    $this->artisan('releases:check')->assertSuccessful();

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.github.com/repos/wxnotify/wxnotify/releases/latest'
        && $request->header('User-Agent') === ['WxNotify']);
});

test('a failed check keeps the previous values', function (Closure $response) {
    $settings = app(UpdateSettings::class);
    $settings->latest_release_version = '0.0.18';
    $settings->latest_release_url = 'https://github.com/wxnotify/wxnotify/releases/tag/v0.0.18';
    $settings->save();

    Http::fake(['api.github.com/*' => $response()]);

    $this->artisan('releases:check')->assertSuccessful();

    expect(storedRelease())->toBe(['0.0.18', 'https://github.com/wxnotify/wxnotify/releases/tag/v0.0.18']);
})->with([
    'rate limited' => [fn () => Http::response(['tag_name' => 'v0.0.19', 'html_url' => 'https://github.com/wxnotify/wxnotify/releases/tag/v0.0.19'], 403)],
    'no release' => [fn () => Http::response(['message' => 'Not Found'], 404)],
    'HTML body' => [fn () => Http::response('<html>Sorry</html>')],
    'unreachable' => [fn () => fn () => throw new ConnectionException('Timed out')],
]);

test('a tag that is not a plain release version is ignored', function (string $tag) {
    fakeLatestRelease($tag);

    $this->artisan('releases:check')->assertSuccessful();

    expect(storedRelease())->toBe([null, null]);
})->with(['nightly', 'v1.0', 'v0.0.20-rc.1', "v0.0.20\n"]);

test('a release page outside the WxNotify repository is ignored', function (string $url) {
    fakeLatestRelease(url: $url);

    $this->artisan('releases:check')->assertSuccessful();

    expect(storedRelease())->toBe([null, null]);
})->with([
    'https://example.com/wxnotify/wxnotify/releases/tag/v0.0.19',
    'https://github.com/wxnotify/wxnotify-evil/releases/tag/v0.0.19',
]);

test('nothing is requested when the check is turned off', function () {
    $settings = app(UpdateSettings::class);
    $settings->update_check_enabled = false;
    $settings->save();

    Http::fake();

    $this->artisan('releases:check')->assertSuccessful();

    Http::assertNothingSent();
});

test('the check is scheduled daily', function () {
    // The schedule is registered when the console application boots.
    Artisan::call('list');

    $event = collect(app(Schedule::class)->events())
        ->first(fn (Event $event): bool => str_contains((string) $event->command, 'releases:check'));

    expect($event?->expression)->toBe('0 0 * * *');
});
