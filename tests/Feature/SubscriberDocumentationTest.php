<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('shows each documentation page to a signed-in subscriber', function (string $slug, string $title) {
    $this->actingAs(User::factory()->create())
        ->get("/kb/{$slug}")
        ->assertOk()
        ->assertSee($title);
})->with([
    ['getting-started', 'Getting started'],
    ['adding-a-place', 'Adding a place'],
    ['adding-a-channel', 'Adding a channel'],
    ['creating-an-alert', 'Creating an alert'],
    ['nothing-arrived', 'Nothing arrived?'],
]);

it('opens the documentation on Getting started', function () {
    $this->actingAs(User::factory()->create())
        ->get('/kb')
        ->assertRedirect(url('/kb/getting-started'));
});

it('sends a signed-out visitor to the dashboard sign-in', function () {
    $this->get('/kb/getting-started')
        ->assertRedirect(route('filament.dashboard.auth.login'));
});

it('links only to documentation pages that exist', function () {
    $files = glob(resource_path('kb/en/*.md'));

    expect($files)->toHaveCount(5);

    foreach ($files as $file) {
        preg_match_all('#\]\(/kb/([a-z-]+)\)#', file_get_contents($file), $links);

        foreach ($links[1] as $slug) {
            expect(resource_path("kb/en/{$slug}.md"))->toBeFile();
        }
    }
});

it('names no plan or price', function () {
    $files = glob(resource_path('kb/en/*.md'));

    expect($files)->toHaveCount(5);

    foreach ($files as $file) {
        expect(file_get_contents($file))->not->toMatch('/\$\d|\b(Free|Plus|Pro) (plan|tier)\b/i');
    }
});

it('offers the matching page on a screen, with nothing in it that leads away', function (string $path, string $page, string $sentence) {
    $this->actingAs(User::factory()->create())
        ->get($path)
        ->assertOk()
        ->assertSee("kb.{$page}", false)
        ->assertSee($sentence)
        ->assertDontSee('Open documentation')
        ->assertDontSee('href="/kb/', false);
})->with([
    'places' => ['/dashboard/locations', 'adding-a-place', 'Nothing is searched while you type.'],
    'new place' => ['/dashboard/locations/create', 'adding-a-place', 'Nothing is searched while you type.'],
    'channels' => ['/dashboard/notification-channels', 'adding-a-channel', 'Codes expire after 15 minutes.'],
    'new channel' => ['/dashboard/connect-channel', 'adding-a-channel', 'Codes expire after 15 minutes.'],
    'alerts' => ['/dashboard/alert-rules', 'creating-an-alert', 'How a product matches'],
    'new alert' => ['/dashboard/alert-rules/create', 'creating-an-alert', 'How a product matches'],
]);

it('offers no help page on other screens', function () {
    $this->actingAs(User::factory()->create())
        ->get('/dashboard')
        ->assertOk()
        ->assertDontSee('kb.adding', false);
});

it('still loads a screen with help when the app locale is not English', function () {
    app()->setLocale('es');

    $this->actingAs(User::factory()->create())
        ->get('/dashboard/locations')
        ->assertOk()
        ->assertSee('kb.adding-a-place', false);
});

it('has a file for every screenshot the pages show', function () {
    $shown = [];

    foreach (glob(resource_path('kb/en/*.md')) as $file) {
        preg_match_all('#!\[[^\]]+\]\((/images/kb/[a-z-]+\.png)\)#', file_get_contents($file), $images);
        $shown = [...$shown, ...$images[1]];
    }

    expect($shown)->not->toBeEmpty();

    foreach ($shown as $image) {
        expect(public_path($image))->toBeFile();
    }
});

it('shows screenshots on the documentation site and in the slide-over', function (string $path) {
    $this->actingAs(User::factory()->create())
        ->get($path)
        ->assertOk()
        ->assertSee('href="/images/kb/place-form.png" target="_blank"', false)
        ->assertSee('src="/images/kb/place-form.png"', false);
})->with(['/kb/adding-a-place', '/dashboard/locations']);
