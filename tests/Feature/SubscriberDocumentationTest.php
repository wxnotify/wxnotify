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
