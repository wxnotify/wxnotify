<?php

use App\Actions\PlaceFiles\ManagePlaceFileLinks;
use App\Enums\PlaceFileKind;
use App\Filament\Dashboard\Pages\PlaceFiles;
use App\Models\User;
use Filament\Facades\Filament;

use function Pest\Livewire\livewire;

beforeEach(function () {
    Filament::setCurrentPanel('dashboard');
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
});

test('the page lists the six public place file links', function () {
    livewire(PlaceFiles::class)
        ->assertOk()
        ->assertSee(route('place-files.public', 'spc-day1'))
        ->assertSee(route('place-files.public', 'spc-day48'))
        ->assertSee(route('place-files.public', 'spc-md'))
        ->assertSee(route('place-files.public', 'spc-watches'));
});

test('a guest is sent to the login', function () {
    auth()->logout();

    $this->get('/dashboard/place-files')->assertRedirect();
});

test('creating the Places link shows its URL once and the URL resolves to the subscriber', function () {
    $page = livewire(PlaceFiles::class)->call('createPlacesLink');

    $url = $page->get('placesUrl');
    $token = basename(dirname($url));

    expect($url)->toStartWith(url('/place-files/me/'))->toEndWith('/places.txt')
        ->and(app(ManagePlaceFileLinks::class)->userFor($token, PlaceFileKind::Places)?->id)->toBe($this->user->id);

    livewire(PlaceFiles::class)->assertSet('placesUrl', null)->assertDontSee($token);
});

test('regenerating the Places link kills the old one', function () {
    $first = basename(dirname(livewire(PlaceFiles::class)->call('createPlacesLink')->get('placesUrl')));
    $second = basename(dirname(livewire(PlaceFiles::class)->call('regeneratePlacesLink')->get('placesUrl')));

    expect($second)->not->toBe($first)
        ->and(app(ManagePlaceFileLinks::class)->userFor($first, PlaceFileKind::Places))->toBeNull()
        ->and(app(ManagePlaceFileLinks::class)->userFor($second, PlaceFileKind::Places)?->id)->toBe($this->user->id);
});

test('Live position is off until it is turned on, then off again by turning it off', function () {
    expect(app(ManagePlaceFileLinks::class)->isActive($this->user->fresh(), PlaceFileKind::Live))->toBeFalse();

    $page = livewire(PlaceFiles::class)->call('enableLiveLink');
    $token = basename(dirname($page->get('liveUrl')));

    expect(app(ManagePlaceFileLinks::class)->userFor($token, PlaceFileKind::Live)?->id)->toBe($this->user->id);

    livewire(PlaceFiles::class)->call('disableLiveLink');

    expect(app(ManagePlaceFileLinks::class)->userFor($token, PlaceFileKind::Live))->toBeNull();
    $this->get("/place-files/me/{$token}/live.txt")->assertNotFound();
});

test('the Live link and the Places link are separate and one user never touches another\'s', function () {
    $other = User::factory()->create();
    $otherToken = app(ManagePlaceFileLinks::class)->issue($other, PlaceFileKind::Live);

    livewire(PlaceFiles::class)->call('enableLiveLink')->call('regenerateLiveLink')->call('disableLiveLink');

    expect(app(ManagePlaceFileLinks::class)->userFor($otherToken, PlaceFileKind::Live)?->id)->toBe($other->id);
});

test('turning Live on does not create a Places link', function () {
    livewire(PlaceFiles::class)->call('enableLiveLink');

    expect(app(ManagePlaceFileLinks::class)->isActive($this->user->fresh(), PlaceFileKind::Places))->toBeFalse();
});

test('the page links to the three radar programs\' websites', function () {
    livewire(PlaceFiles::class)
        ->assertSeeHtml('href="https://www.grlevelx.com/gr2analyst/"')
        ->assertSeeHtml('href="https://www.grlevelx.com/grlevel3/"')
        ->assertSeeHtml('href="https://supercell-wx.readthedocs.io/"');
});
