<?php

use App\Models\User;
use Filament\Facades\Filament;

test('the current version has release notes', function () {
    $current = config('filament-feature-showcase.current');

    expect($current)->toMatch('/^\d+\.\d+\.\d+(-[0-9A-Za-z.-]+)?$/');

    // The version holds dots, so it cannot be read with config() dot notation.
    $release = config('filament-feature-showcase.changelog')[$current] ?? null;

    expect($release)->not->toBeNull()
        ->and(trim($release['title']))->not->toBeEmpty()
        ->and($release['features'])->not->toBeEmpty();

    foreach ($release['features'] as $feature) {
        expect(trim($feature['title']))->not->toBeEmpty()
            ->and(trim($feature['description']))->not->toBeEmpty();
    }
});

test('only the admin panel has the showcase', function () {
    expect(Filament::getPanel('admin')->hasPlugin('filament-feature-showcase'))->toBeTrue()
        ->and(Filament::getPanel('dashboard')->hasPlugin('filament-feature-showcase'))->toBeFalse();
});

test('dismissing records the version for that admin', function () {
    $staff = User::factory()->create(['is_staff' => true]);

    $this->actingAs($staff)
        ->post(route('filament-feature-showcase.dismiss'), ['version' => '0.0.18'])
        ->assertSuccessful();

    expect($staff->fresh()->preferences['last_seen_version'])->toBe('0.0.18');
});

test('an admin page shows the version', function () {
    $this->actingAs(User::factory()->create(['is_staff' => true]))
        ->get('/admin')
        ->assertOk()
        ->assertSee('v'.config('filament-feature-showcase.current'));
});

test('the sign-in page does not show the version or release notes to a guest', function () {
    $current = config('filament-feature-showcase.current');

    $this->get('/admin/login')
        ->assertOk()
        ->assertDontSee($current)
        ->assertDontSee(config('filament-feature-showcase.changelog')[$current]['title']);
});

test('an admin page shows staff the release notes', function () {
    $current = config('filament-feature-showcase.current');

    $this->actingAs(User::factory()->create(['is_staff' => true]))
        ->get('/admin')
        ->assertOk()
        ->assertSee(config('filament-feature-showcase.changelog')[$current]['title']);
});
