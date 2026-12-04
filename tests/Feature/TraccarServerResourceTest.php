<?php

use App\Enums\Tier;
use App\Filament\Dashboard\Resources\TraccarServers\Pages\CreateTraccarServer;
use App\Filament\Dashboard\Resources\TraccarServers\Pages\EditTraccarServer;
use App\Filament\Dashboard\Resources\TraccarServers\Pages\ListTraccarServers;
use App\Filament\Dashboard\Resources\TraccarServers\TraccarServerResource;
use App\Models\TraccarServer;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\assertDatabaseMissing;
use function Pest\Livewire\livewire;

test('the list page explains what it\'s for', function () {
    $this->actingAs(User::factory()->create(['tier_override' => Tier::Plus]));

    livewire(ListTraccarServers::class)
        ->assertSee('Your own Traccar server connections');
});

test('a Plus subscriber can create a Traccar server that polls successfully', function () {
    $user = User::factory()->create(['tier_override' => Tier::Plus]);
    $this->actingAs($user);

    Http::fake(['traccar.example.com/api/positions' => Http::response([])]);

    livewire(CreateTraccarServer::class)
        ->fillForm(['label' => 'Home Server', 'base_url' => 'https://traccar.example.com', 'api_token' => 'tok123'])
        ->call('create')
        ->assertNotified()
        ->assertHasNoFormErrors()
        ->assertRedirect(TraccarServerResource::getUrl('index'));

    $server = TraccarServer::where('user_id', $user->id)->where('label', 'Home Server')->sole();
    expect($server->last_polled_at)->not->toBeNull();
    expect($server->last_poll_error)->toBeNull();
});

test('a server that fails to poll is not created', function () {
    $user = User::factory()->create(['tier_override' => Tier::Plus]);
    $this->actingAs($user);

    Http::fake(['bad.example.com/api/positions' => Http::response(['error' => 'Unauthorized'], 401)]);

    livewire(CreateTraccarServer::class)
        ->fillForm(['label' => 'Broken Server', 'base_url' => 'https://bad.example.com', 'api_token' => 'wrong-token'])
        ->call('create')
        ->assertNotified();

    assertDatabaseMissing(TraccarServer::class, ['user_id' => $user->id, 'label' => 'Broken Server']);
});

test('a server that cannot be reached at all is not created', function () {
    $user = User::factory()->create(['tier_override' => Tier::Plus]);
    $this->actingAs($user);

    Http::fake(['unreachable.example.com/*' => fn () => throw new ConnectionException('Connection refused')]);

    livewire(CreateTraccarServer::class)
        ->fillForm(['label' => 'Unreachable Server', 'base_url' => 'https://unreachable.example.com', 'api_token' => 'tok123'])
        ->call('create')
        ->assertNotified();

    assertDatabaseMissing(TraccarServer::class, ['user_id' => $user->id, 'label' => 'Unreachable Server']);
});

test('a rejected token is named in the create notification', function () {
    $user = User::factory()->create(['tier_override' => Tier::Plus]);
    $this->actingAs($user);

    Http::fake(['rejecting.example.com/*' => Http::response('', 401)]);

    livewire(CreateTraccarServer::class)
        ->fillForm(['label' => 'Rejecting Server', 'base_url' => 'https://rejecting.example.com', 'api_token' => 'tok123'])
        ->call('create');

    expect(sentNotificationBodies())->toContain('The server rejected the API token (HTTP 401)');
    assertDatabaseMissing(TraccarServer::class, ['user_id' => $user->id, 'label' => 'Rejecting Server']);
});

test('a Free subscriber cannot access the resource at all', function () {
    $user = User::factory()->create(['tier_override' => Tier::Free]);
    $this->actingAs($user);

    expect(TraccarServerResource::canAccess())->toBeFalse();
});

test('a Plus subscriber is blocked from creating a second server', function () {
    $user = User::factory()->create(['tier_override' => Tier::Plus]);
    TraccarServer::factory()->for($user)->create();
    $this->actingAs($user);

    // The tier-limit check runs before the connectivity probe, so no HTTP
    // call should happen here at all -- Http::fake() with no responses
    // configured means any unexpected call fails loudly rather than
    // silently hitting the real network.
    Http::fake();

    livewire(CreateTraccarServer::class)
        ->fillForm(['label' => 'Second Server', 'base_url' => 'https://two.example.com', 'api_token' => 'tok456'])
        ->call('create')
        ->assertNotified();

    expect(TraccarServer::where('user_id', $user->id)->count())->toBe(1);
    Http::assertNothingSent();
});

test('a healthy server (no poll error) shows "OK" in the Polling Status column, not a blank cell', function () {
    // Regression test: Filament's TextColumn checks blank($state) on the
    // raw database value BEFORE formatStateUsing() ever runs, so a
    // formatStateUsing(fn ($state) => $state ?? 'OK') closure is never
    // reached for a null last_poll_error -- the cell rendered genuinely
    // blank until this was caught and fixed with ->placeholder('OK').
    $user = User::factory()->create(['tier_override' => Tier::Plus]);
    TraccarServer::factory()->for($user)->create(['last_poll_error' => null]);
    $this->actingAs($user);

    livewire(ListTraccarServers::class)
        ->assertSee('OK');
});

test('a server with a poll error shows that error in the Polling Status column', function () {
    $user = User::factory()->create(['tier_override' => Tier::Plus]);
    TraccarServer::factory()->for($user)->create(['last_poll_error' => 'Traccar server unreachable or returned an error.']);
    $this->actingAs($user);

    livewire(ListTraccarServers::class)
        ->assertSee('Traccar server unreachable or returned an error.');
});

test('the list only shows the current user\'s own servers', function () {
    $user = User::factory()->create(['tier_override' => Tier::Pro]);
    $other = User::factory()->create(['tier_override' => Tier::Pro]);
    $mine = TraccarServer::factory()->for($user)->create();
    TraccarServer::factory()->for($other)->create();
    $this->actingAs($user);

    livewire(ListTraccarServers::class)
        ->assertCanSeeTableRecords([$mine]);
});

test('an existing server can be edited', function () {
    $user = User::factory()->create(['tier_override' => Tier::Pro]);
    $server = TraccarServer::factory()->for($user)->create();
    $this->actingAs($user);

    livewire(EditTraccarServer::class, ['record' => $server->id])
        ->fillForm(['label' => 'Renamed'])
        ->call('save')
        ->assertNotified()
        ->assertHasNoFormErrors();

    assertDatabaseHas(TraccarServer::class, ['id' => $server->id, 'label' => 'Renamed']);
});

test('a Traccar server pointing at a private address is rejected in cloud mode', function () {
    config(['wxnotify.mode' => 'cloud']);
    $this->actingAs(User::factory()->create(['tier_override' => Tier::Plus]));
    Http::fake();

    livewire(CreateTraccarServer::class)
        ->fillForm(['label' => 'Internal', 'base_url' => 'http://192.168.1.50:8082', 'api_token' => 'tok'])
        ->call('create')
        ->assertHasFormErrors(['base_url']);

    expect(TraccarServer::count())->toBe(0);
    Http::assertNothingSent();
});

test('a Traccar server pointing at a private address is accepted in selfhost mode', function () {
    config(['wxnotify.mode' => 'selfhost']);
    $user = User::factory()->create(['tier_override' => Tier::Plus]);
    $this->actingAs($user);
    Http::fake(['192.168.1.50:8082/api/positions' => Http::response([])]);

    livewire(CreateTraccarServer::class)
        ->fillForm(['label' => 'LAN', 'base_url' => 'http://192.168.1.50:8082', 'api_token' => 'tok'])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(TraccarServer::where('user_id', $user->id)->where('label', 'LAN')->exists())->toBeTrue();
});

test('the metadata address is rejected even in selfhost mode', function () {
    config(['wxnotify.mode' => 'selfhost']);
    $this->actingAs(User::factory()->create(['tier_override' => Tier::Plus]));

    livewire(CreateTraccarServer::class)
        ->fillForm(['label' => 'Bad', 'base_url' => 'http://169.254.169.254', 'api_token' => 'tok'])
        ->call('create')
        ->assertHasFormErrors(['base_url']);
});

test('editing a server to a private address is rejected in cloud mode', function () {
    config(['wxnotify.mode' => 'cloud']);
    $user = User::factory()->create(['tier_override' => Tier::Plus]);
    $this->actingAs($user);
    $server = TraccarServer::factory()->for($user)->create(['base_url' => 'https://traccar.example.com']);

    livewire(EditTraccarServer::class, ['record' => $server->id])
        ->fillForm(['base_url' => 'http://10.0.0.5:8082'])
        ->call('save')
        ->assertHasFormErrors(['base_url']);

    expect($server->fresh()->base_url)->toBe('https://traccar.example.com');
});

test('saving an edited server returns to the list', function () {
    $user = User::factory()->create(['tier_override' => Tier::Plus]);
    $server = TraccarServer::factory()->for($user)->create(['base_url' => 'https://traccar.example.com']);
    $this->actingAs($user);

    livewire(EditTraccarServer::class, ['record' => $server->id])
        ->fillForm(['label' => 'Renamed'])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertRedirect(TraccarServerResource::getUrl('index'));
});
