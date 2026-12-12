<?php

use App\Models\AlertRule;
use App\Models\NotificationChannel;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->accessToken = $this->user->createToken('Pixel 9', ['app']);
    $this->bearer = $this->accessToken->plainTextToken;
});

function pushRegister($test, array $body = [], ?string $bearer = null)
{
    // The guard caches the first request's user for the rest of the test.
    app('auth')->forgetGuards();

    return $test->withToken($bearer ?? $test->bearer)->putJson('/api/v1/push-token', $body + ['token' => 'fcm-token-1', 'platform' => 'android']);
}

test('registering creates a verified device channel tied to the calling token', function () {
    pushRegister($this)->assertNoContent();

    $channel = NotificationChannel::query()->where('channel_type', 'mobile_push')->sole();

    expect($channel->user_id)->toBe($this->user->id)
        ->and($channel->label)->toBe('Pixel 9')
        ->and($channel->personal_access_token_id)->toBe($this->accessToken->accessToken->id)
        ->and($channel->isVerified())->toBeTrue()
        ->and($channel->apprise_url)->toBeNull()
        ->and($channel->config)->toBe(['fcm_token' => 'fcm-token-1', 'platform' => 'android'])
        ->and($channel->device_token_hash)->toBe(hash('sha256', 'fcm-token-1'));
});

test('registering again from the same sign-in updates the one channel and keeps a renamed label', function () {
    pushRegister($this)->assertNoContent();
    NotificationChannel::query()->where('channel_type', 'mobile_push')->update(['label' => 'My phone']);

    pushRegister($this, ['token' => 'fcm-token-2', 'platform' => 'ios'])->assertNoContent();

    $channel = NotificationChannel::query()->where('channel_type', 'mobile_push')->sole();
    expect($channel->label)->toBe('My phone')
        ->and($channel->config)->toBe(['fcm_token' => 'fcm-token-2', 'platform' => 'ios'])
        ->and($channel->device_token_hash)->toBe(hash('sha256', 'fcm-token-2'));
});

test('a rule that already uses the channel keeps using it after a token refresh', function () {
    pushRegister($this)->assertNoContent();
    $channel = NotificationChannel::query()->where('channel_type', 'mobile_push')->sole();
    AlertRule::factory()->for($this->user)->create()->notificationChannels()->attach($channel->id);

    pushRegister($this, ['token' => 'fcm-token-2'])->assertNoContent();

    expect(DB::table('alert_rule_notification_channel')->where('notification_channel_id', $channel->id)->count())->toBe(1);
});

test('a phone handed to another account stops receiving the old account\'s alerts, which keep the channel', function () {
    $other = User::factory()->create();
    $stale = NotificationChannel::factory()->for($other)->mobilePush('fcm-token-1')->create();
    $rule = AlertRule::factory()->for($other)->create();
    $rule->notificationChannels()->attach($stale->id);

    pushRegister($this)->assertNoContent();

    expect($stale->fresh()->dormantReason())->toBe('signed_out')
        ->and($stale->fresh()->config)->not->toHaveKey('fcm_token')
        ->and($stale->fresh()->device_token_hash)->toBeNull()
        ->and($rule->notificationChannels()->pluck('notification_channels.id')->all())->toBe([$stale->id]);
});

test('an older sign-in of the same account on the same phone hands its channel over', function () {
    $older = $this->user->createToken('Pixel 9 (old install)', ['app']);
    $stale = NotificationChannel::factory()->for($this->user)->mobilePush('fcm-token-1')
        ->create(['personal_access_token_id' => $older->accessToken->id]);

    pushRegister($this)->assertNoContent();

    expect(NotificationChannel::query()->where('channel_type', 'mobile_push')->sole()->id)->toBe($stale->id)
        ->and($stale->fresh()->personal_access_token_id)->toBe($this->accessToken->accessToken->id);
});

test('the request is validated', function (array $body) {
    $this->withToken($this->bearer)->putJson('/api/v1/push-token', $body)->assertUnprocessable();

    expect(NotificationChannel::query()->where('channel_type', 'mobile_push')->count())->toBe(0);
})->with([
    'no token' => [['platform' => 'ios']],
    'empty token' => [['token' => '', 'platform' => 'ios']],
    'token too long' => [['token' => str_repeat('a', 4097), 'platform' => 'ios']],
    'no platform' => [['token' => 'x']],
    'unknown platform' => [['token' => 'x', 'platform' => 'windows']],
    'an APNs hex token' => [['token' => str_repeat('ab12', 16), 'platform' => 'ios']],
    'an uppercase APNs hex token' => [['token' => strtoupper(str_repeat('ab12', 20)), 'platform' => 'ios']],
]);

test('an FCM-shaped token is accepted', function (string $token) {
    pushRegister($this, ['token' => $token])->assertNoContent();

    expect(NotificationChannel::query()->where('channel_type', 'mobile_push')->sole()->config['fcm_token'])->toBe($token);
})->with([
    'a short token' => ['fcm-token-1'],
    'a colon-separated token' => ['dXyz123abc:APA91bHun4MxP5egoKMwt2KZFBaFUH-1RYqx_example-token'],
]);

test('unregistering keeps the channel on its alerts, with no push token, and is repeatable', function () {
    pushRegister($this)->assertNoContent();
    $channel = NotificationChannel::query()->where('channel_type', 'mobile_push')->sole();
    $rule = AlertRule::factory()->for($this->user)->create();
    $rule->notificationChannels()->attach($channel->id);

    $this->withToken($this->bearer)->deleteJson('/api/v1/push-token')->assertNoContent();
    $this->withToken($this->bearer)->deleteJson('/api/v1/push-token')->assertNoContent();

    expect($channel->fresh()->dormantReason())->toBe('off')
        ->and($channel->fresh()->config)->toBe(['platform' => 'android'])
        ->and($rule->notificationChannels()->count())->toBe(1);
});

test('unregistering leaves other devices alone', function () {
    pushRegister($this)->assertNoContent();
    $otherPhone = $this->user->createToken('iPad', ['app']);
    pushRegister($this, ['token' => 'fcm-token-ipad', 'platform' => 'ios'], $otherPhone->plainTextToken)->assertNoContent();

    $this->app['auth']->forgetGuards();
    $this->withToken($this->bearer)->deleteJson('/api/v1/push-token')->assertNoContent();

    expect(NotificationChannel::query()->where('channel_type', 'mobile_push')->get()->mapWithKeys(fn (NotificationChannel $channel): array => [$channel->label => $channel->dormantReason()])->all())
        ->toEqual(['Pixel 9' => 'off', 'iPad' => null]);
});

function registeredRulePhone($test): array
{
    pushRegister($test)->assertNoContent();
    $channel = NotificationChannel::query()->where('channel_type', 'mobile_push')->sole();
    $rule = AlertRule::factory()->for($test->user)->create();
    $rule->notificationChannels()->attach($channel->id);

    return [$channel, $rule];
}

test('signing out or revoking a device keeps its channel on its alerts, signed out', function () {
    [$channel, $rule] = registeredRulePhone($this);

    $this->withToken($this->bearer)->deleteJson('/api/v1/auth/token')->assertNoContent();

    expect($channel->fresh()->dormantReason())->toBe('signed_out')
        ->and($rule->notificationChannels()->count())->toBe(1);
});

test('pruning expired sign-ins keeps the phone\'s channel', function () {
    [$channel, $rule] = registeredRulePhone($this);
    $this->accessToken->accessToken->fresh()->forceFill(['expires_at' => now()->subDays(2)])->save();

    $this->artisan('sanctum:prune-expired --hours=24')->assertSuccessful();

    expect($channel->fresh()->personal_access_token_id)->toBeNull()
        ->and($rule->notificationChannels()->count())->toBe(1);
});

test('requests without the app ability are refused', function () {
    $script = $this->user->createToken('My script', ['api'])->plainTextToken;

    pushRegister($this, bearer: $script)->assertForbidden();
    $this->withToken($script)->deleteJson('/api/v1/push-token')->assertForbidden();
    $this->app['auth']->forgetGuards();
    $this->withoutToken()->putJson('/api/v1/push-token', ['token' => 'x', 'platform' => 'ios'])->assertUnauthorized();
});

test('the push token is never echoed, logged or written to the activity log', function () {
    pushRegister($this, ['token' => 'super-secret-fcm-token'])->assertNoContent()->assertContent('');

    expect(Activity::query()->get()->toJson())->not->toContain('super-secret-fcm-token');
    // The registration logs the channel as created, attributed to the subscriber.
    $entry = Activity::query()->where('subject_type', NotificationChannel::class)->where('event', 'created')->first();
    expect($entry)->not->toBeNull()->and($entry->causer_id)->toBe($this->user->id);
});

function dormantRulePhone(User $user, string $label = 'Pixel 9', string $token = 'old-fcm-token', string $platform = 'android'): NotificationChannel
{
    $channel = NotificationChannel::factory()->for($user)->mobilePush($token, $platform)->signedOut()->create(['label' => $label]);
    AlertRule::factory()->for($user)->create()->notificationChannels()->attach($channel->id);

    return $channel;
}

function ownChannel($test): NotificationChannel
{
    return NotificationChannel::query()->where('personal_access_token_id', $test->accessToken->accessToken->id)->sole();
}

test('signing in again with the same push token takes the channel back, whatever its name', function () {
    $old = dormantRulePhone($this->user, 'My renamed phone', 'fcm-token-1');

    pushRegister($this)->assertNoContent();

    expect(ownChannel($this)->id)->toBe($old->id)
        ->and($old->fresh()->label)->toBe('My renamed phone')
        ->and($old->fresh()->dormantReason())->toBeNull()
        ->and(DB::table('alert_rule_notification_channel')->where('notification_channel_id', $old->id)->count())->toBe(1);
});

test('a reinstall takes back the only signed-out phone of the same name', function () {
    $old = dormantRulePhone($this->user);

    pushRegister($this)->assertNoContent();

    expect(ownChannel($this)->id)->toBe($old->id)
        ->and($old->fresh()->device_token_hash)->toBe(hash('sha256', 'fcm-token-1'))
        ->and(NotificationChannel::query()->count())->toBe(1);
});

test('a phone of the same name is not taken when the match is unsafe', function (Closure $arrange) {
    $others = $arrange($this->user);

    pushRegister($this)->assertNoContent();

    expect($others)->not->toContain(ownChannel($this)->id)
        ->and(NotificationChannel::query()->whereIn('id', $others)->pluck('device_token_hash')->all())
        ->not->toContain(hash('sha256', 'fcm-token-1'));
})->with([
    'two signed-out phones share the name' => [fn (User $user): array => [dormantRulePhone($user)->id, dormantRulePhone($user, token: 'older-fcm-token')->id]],
    'another platform' => [fn (User $user): array => [dormantRulePhone($user, platform: 'ios')->id]],
    'another account' => [fn (User $user): array => [dormantRulePhone(User::factory()->create())->id]],
    'a live phone' => [fn (User $user): array => [NotificationChannel::factory()->for($user)->mobilePush('live-token')->create(['label' => 'Pixel 9'])->id]],
]);

test('turning notifications off and on again keeps the channel', function () {
    [$channel] = registeredRulePhone($this);

    $this->withToken($this->bearer)->deleteJson('/api/v1/push-token')->assertNoContent();
    pushRegister($this, ['token' => 'fcm-token-new'])->assertNoContent();

    expect(ownChannel($this)->id)->toBe($channel->id)
        ->and($channel->fresh()->dormantReason())->toBeNull();
});
