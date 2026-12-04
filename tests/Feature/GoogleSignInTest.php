<?php

use App\Models\User;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;

use function Pest\Laravel\assertAuthenticatedAs;
use function Pest\Laravel\assertDatabaseCount;
use function Pest\Laravel\assertGuest;
use function Pest\Laravel\get;

beforeEach(function () {
    config([
        'services.google.client_id' => 'test-client',
        'services.google.client_secret' => 'test-secret',
        'services.google.redirect' => 'http://localhost/dashboard/oauth/callback/google',
    ]);
});

function fakeGoogleSignIn(string $email): void
{
    Socialite::fake('google', (new GoogleUser)->map(['id' => 'google-1', 'name' => 'Gail', 'email' => $email]));
}

it('will not link Google to an account whose email was never verified', function () {
    User::factory()->unverified()->create(['email' => 'victim@example.test']);
    fakeGoogleSignIn('victim@example.test');

    get('/dashboard/oauth/callback/google')
        ->assertRedirect(route('filament.dashboard.auth.login'))
        ->assertSessionHas('filament-socialite-login-error');

    assertGuest();
    assertDatabaseCount('socialite_users', 0);
});

it('links Google to a verified account with the same email', function () {
    $user = User::factory()->create(['email' => 'owner@example.test']);
    fakeGoogleSignIn('owner@example.test');

    get('/dashboard/oauth/callback/google')->assertRedirect();

    assertAuthenticatedAs($user);
    assertDatabaseCount('socialite_users', 1);
});

it('shows the Google button when all credentials are set', function () {
    get('/dashboard/login')->assertOk()->assertSee('/dashboard/oauth/google');
});

it('hides the Google button when a credential is blank', function (string $key) {
    config(["services.google.{$key}" => '']);

    get('/dashboard/login')->assertOk()->assertDontSee('/dashboard/oauth/google');
})->with(['client_id', 'client_secret', 'redirect']);
