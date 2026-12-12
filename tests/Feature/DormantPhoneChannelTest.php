<?php

use App\Actions\Alerts\CanShowHeldAlertInApp;
use App\Jobs\DeliverScheduledAlert;
use App\Jobs\DeliverWeatherAlert;
use App\Jobs\SendQuietAlertBadge;
use App\Models\AlertRule;
use App\Models\DeliveryLog;
use App\Models\IngestedProduct;
use App\Models\NotificationChannel;
use App\Support\ChannelDeletionGuard;
use App\Support\Delivery\ChannelDispatcher;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Http::fake();
    $this->rule = AlertRule::factory()->create(['category' => 'weather_alerts', 'matching_mode' => 'nationwide', 'location_id' => null]);
    $this->phone = fn () => NotificationChannel::factory()->for($this->rule->user)->mobilePush(platform: 'ios');
});

dataset('dormant phones', [
    'signed out' => [fn () => ($this->phone)()->signedOut()->create(), 'This phone is signed out of the app.'],
    'expired sign-in' => [function () {
        $channel = ($this->phone)()->create();
        $channel->personalAccessToken->forceFill(['expires_at' => now()->subMinute()])->save();

        return $channel->fresh();
    }, 'This phone is signed out of the app.'],
    'notifications off' => [fn () => ($this->phone)()->pushOff()->create(), 'Notifications are turned off on this phone.'],
]);

test('a phone with a live sign-in is not dormant', function () {
    expect(($this->phone)()->create()->dormantReason())->toBeNull()
        ->and(NotificationChannel::factory()->create()->dormantReason())->toBeNull();
});

test('a dormant phone is refused before any request', function (NotificationChannel $channel, string $refusal) {
    $dispatcher = app(ChannelDispatcher::class);

    expect($dispatcher->send($channel, 'Body', 'Title')->error)->toBe($refusal)
        ->and($dispatcher->sendAppBadge($channel, 3)->error)->toBe($refusal)
        ->and(app(CanShowHeldAlertInApp::class)($channel))->toBeFalse();

    Http::assertNothingSent();
})->with('dormant phones');

test('delivery jobs skip a dormant phone without a log row', function (NotificationChannel $channel) {
    $product = IngestedProduct::factory()->create(['text' => 'Tornado Warning issued for...']);
    $dispatcher = app(ChannelDispatcher::class);

    (new DeliverWeatherAlert($this->rule->id, $channel->id, $product->id))->handle($dispatcher);
    (new DeliverScheduledAlert($this->rule->id, $channel->id, 'Daily summary', 'Today: Sunny.'))->handle($dispatcher);
    app()->call([new SendQuietAlertBadge($channel->id), 'handle']);

    expect(DeliveryLog::count())->toBe(0);
    Http::assertNothingSent();
})->with('dormant phones');

test('a dormant phone does not count as another channel when one is deleted', function (string $state) {
    $email = NotificationChannel::factory()->for($this->rule->user)->email()->create();
    $phone = ($this->phone)()->{$state}()->create();
    $this->rule->notificationChannels()->sync([$email->id, $phone->id]);

    expect(ChannelDeletionGuard::alertsLeftWithoutChannel($email)->modelKeys())->toBe([$this->rule->id])
        ->and(ChannelDeletionGuard::alertsKeepingOtherChannels($email))->toBe(0)
        ->and(ChannelDeletionGuard::alertsLeftWithoutChannel($phone))->toHaveCount(0)
        ->and(ChannelDeletionGuard::alertsKeepingOtherChannels($phone))->toBe(1);
})->with(['signedOut', 'pushOff']);

test('rolling the migration back removes signed-out phones, which older code would send to', function () {
    $live = ($this->phone)()->create();
    $signedOut = ($this->phone)()->signedOut()->create();
    $email = NotificationChannel::factory()->for($this->rule->user)->email()->create();
    $migration = require database_path('migrations/2026_12_12_000001_keep_phone_channels_when_their_token_is_deleted.php');

    $migration->down();

    expect(NotificationChannel::query()->orderBy('id')->pluck('id')->all())->toBe([$live->id, $email->id])
        ->and(NotificationChannel::find($signedOut->id))->toBeNull();
});
