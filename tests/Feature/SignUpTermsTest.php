<?php

use App\Filament\Dashboard\Pages\Auth\Register;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;

use function Pest\Laravel\get;
use function Pest\Livewire\livewire;

beforeEach(function () {
    Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => true])]);
});

function publishLegalPages(): void
{
    config([
        'wxnotify.legal.terms_url' => 'https://example.test/terms-of-use.html',
        'wxnotify.legal.privacy_url' => 'https://example.test/privacy-policy.html',
        'wxnotify.legal.disclaimer_url' => 'https://example.test/disclaimer.html',
    ]);
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function signUpForm(array $overrides = []): array
{
    return [
        'name' => 'Jane Subscriber',
        'email' => 'jane@example.com',
        'password' => 'Sup3r$ecret!',
        'passwordConfirmation' => 'Sup3r$ecret!',
        'turnstile_token' => 'valid-token',
        ...$overrides,
    ];
}

test('sign-up links the legal pages', function () {
    publishLegalPages();

    get('/dashboard/register')
        ->assertOk()
        ->assertSee('https://example.test/terms-of-use.html')
        ->assertSee('https://example.test/privacy-policy.html')
        ->assertSee('https://example.test/disclaimer.html');
});

test('no account is created until the terms are agreed to', function () {
    publishLegalPages();

    livewire(Register::class)
        ->fillForm(signUpForm(['accept_terms' => false]))
        ->call('register')
        ->assertHasFormErrors(['accept_terms']);

    expect(User::query()->where('email', 'jane@example.com')->exists())->toBeFalse();
});

test('agreeing records when the terms were accepted', function () {
    publishLegalPages();
    $this->freezeSecond();

    livewire(Register::class)
        ->fillForm(signUpForm(['accept_terms' => true]))
        ->call('register')
        ->assertHasNoFormErrors();

    expect(User::query()->where('email', 'jane@example.com')->sole()->terms_accepted_at?->equalTo(now()))->toBeTrue();
});

test('an install with no legal pages asks for no agreement and records none', function () {
    config(['wxnotify.legal' => ['terms_url' => null, 'privacy_url' => null, 'disclaimer_url' => null]]);

    livewire(Register::class)
        ->assertFormFieldHidden('accept_terms')
        ->fillForm(signUpForm())
        ->call('register')
        ->assertHasNoFormErrors();

    expect(User::query()->where('email', 'jane@example.com')->sole()->terms_accepted_at)->toBeNull();
});

test('the pages with a Google button say that continuing accepts the terms', function (string $page) {
    publishLegalPages();
    config([
        'services.google.client_id' => 'test-client',
        'services.google.client_secret' => 'test-secret',
        'services.google.redirect' => 'http://localhost/dashboard/oauth/callback/google',
    ]);

    get($page)->assertOk()->assertSee('new account with Google');
})->with(['/dashboard/login', '/dashboard/register']);

test('with no Google button there is no Google notice', function () {
    publishLegalPages();
    config(['services.google.client_id' => null]);

    get('/dashboard/login')->assertOk()->assertDontSee('new account with Google');
});

test('a new Google account records when the terms were accepted', function () {
    publishLegalPages();
    $this->freezeSecond();
    config([
        'services.google.client_id' => 'test-client',
        'services.google.client_secret' => 'test-secret',
        'services.google.redirect' => 'http://localhost/dashboard/oauth/callback/google',
    ]);
    Socialite::fake('google', (new GoogleUser)->map(['id' => 'google-1', 'name' => 'Gail', 'email' => 'gail@example.test']));

    get('/dashboard/oauth/callback/google')->assertRedirect();

    expect(User::query()->where('email', 'gail@example.test')->sole()->terms_accepted_at?->equalTo(now()))->toBeTrue();
});
