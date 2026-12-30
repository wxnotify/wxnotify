<?php

use App\Filament\Admin\Pages\AppSettings;
use App\Models\User;
use App\Settings\SecretSettings;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;

use function Pest\Livewire\livewire;

const GEOCODIO_PAGE_KEY = 'FAKE_page_geocodio_key_789';

function geocodioStoreKey(?string $key): void
{
    $secrets = app(SecretSettings::class);
    $secrets->geocodio_api_key = $key;
    $secrets->save();
}

beforeEach(function () {
    Filament::setCurrentPanel('admin');
    $this->owner = User::factory()->create(['is_staff' => true, 'is_owner' => true]);
    $this->staff = User::factory()->create(['is_staff' => true, 'is_owner' => false]);
});

test('the owner saves a Geocodio key, which is stored encrypted and never pre-filled', function () {
    $this->actingAs($this->owner);

    $component = livewire(AppSettings::class)
        ->fillForm(['geocodio_api_key' => '  '.GEOCODIO_PAGE_KEY.'  '])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertFormSet(['geocodio_api_key' => null])
        ->assertDontSee(GEOCODIO_PAGE_KEY, false);

    $payload = DB::table('settings')->where('group', 'secrets')->where('name', 'geocodio_api_key')->value('payload');

    expect(app(SecretSettings::class)->refresh()->geocodio_api_key)->toBe(GEOCODIO_PAGE_KEY)
        ->and($payload)->not->toContain(GEOCODIO_PAGE_KEY)
        ->and(json_encode($component->get('data')))->not->toContain(GEOCODIO_PAGE_KEY);
});

test('a blank field keeps the Geocodio key and the remove checkbox clears it', function () {
    geocodioStoreKey(GEOCODIO_PAGE_KEY);
    $this->actingAs($this->owner);

    livewire(AppSettings::class)->call('save')->assertHasNoFormErrors();
    expect(app(SecretSettings::class)->refresh()->geocodio_api_key)->toBe(GEOCODIO_PAGE_KEY);

    livewire(AppSettings::class)
        ->fillForm(['clear_geocodio_api_key' => true])
        ->call('save')
        ->assertHasNoFormErrors();
    expect(app(SecretSettings::class)->refresh()->geocodio_api_key)->toBeNull();
});

test('staff who are not the owner cannot see or set the Geocodio key', function () {
    geocodioStoreKey(GEOCODIO_PAGE_KEY);
    $this->actingAs($this->staff);

    livewire(AppSettings::class)
        ->assertFormFieldHidden('geocodio_api_key')
        ->assertFormFieldHidden('clear_geocodio_api_key')
        ->set('data.geocodio_api_key', 'staff-key')
        ->set('data.clear_geocodio_api_key', true)
        ->call('save');

    expect(app(SecretSettings::class)->refresh()->geocodio_api_key)->toBe(GEOCODIO_PAGE_KEY);
});
