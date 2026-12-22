<?php

use App\Actions\Weather\BuildDailySummaryMessage;
use App\Actions\Weather\EvaluateThresholdAlert;
use App\Actions\Weather\GetGridpointForecastData;
use App\Actions\Weather\MatchLightningFlashes;
use App\Jobs\DeliverScheduledAlert;
use App\Jobs\SendQuietAlertBadge;
use App\Models\AlertRule;
use App\Models\AlertSchedule;
use App\Models\DeliveryLog;
use App\Models\Location;
use App\Models\NotificationChannel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Queue::fake();
    // 02:00 in Chicago, inside the factory schedule's quiet night.
    $this->travelTo(Carbon::parse('2027-01-05 08:00:00', 'UTC'));
    $this->schedule = AlertSchedule::factory()->create(['send_tornado_warnings' => true]);
    $this->user = $this->schedule->user;
    $this->location = Location::factory()->for($this->user)->withFix(39, -95)->create(['timezone' => 'America/Chicago']);
});

function heldRule(array $attributes, NotificationChannel ...$channels): AlertRule
{
    $rule = AlertRule::factory()->for(test()->user)->create(['location_id' => test()->location->id, 'alert_schedule_id' => test()->schedule->id, ...$attributes]);
    $rule->notificationChannels()->attach(collect($channels)->pluck('id')->all());

    return $rule;
}

function heldStrike(): void
{
    (new MatchLightningFlashes)([['id' => 'f1', 'lat' => 39.0, 'lon' => -95.0]]);
}

test('a held lightning alert writes one suppressed row per channel and sends nothing', function () {
    $email = NotificationChannel::factory()->for($this->user)->email()->create();
    $phone = NotificationChannel::factory()->for($this->user)->mobilePush('token', 'ios')->create();
    $rule = heldRule(['category' => 'lightning', 'radius_miles' => 10], $email, $phone);

    heldStrike();

    $rows = DeliveryLog::where('alert_rule_id', $rule->id)->get();
    expect($rows)->toHaveCount(2)
        ->and($rows->pluck('status')->unique()->all())->toBe(['suppressed'])
        ->and($rows->pluck('batch_key')->unique())->toHaveCount(1)
        ->and($rows->firstWhere('notification_channel_id', $phone->id)->in_app)->toBeTrue()
        ->and($rows->firstWhere('notification_channel_id', $email->id)->in_app)->toBeFalse();
    Queue::assertNotPushed(DeliverScheduledAlert::class);
    Queue::assertPushed(SendQuietAlertBadge::class, 1);

    app('auth')->forgetGuards();
    $token = $this->user->createToken('Pixel 9', ['app'])->plainTextToken;
    $this->withToken($token)->getJson('/api/v1/alerts')->assertOk()->assertJsonCount(1, 'data');
});

test('a dormant phone channel gets no held row', function () {
    $phone = NotificationChannel::factory()->for($this->user)->mobilePush('token')->pushOff()->create();
    heldRule(['category' => 'lightning', 'radius_miles' => 10], $phone);

    heldStrike();

    expect(DeliveryLog::count())->toBe(0);
});

test('a held threshold alert writes the suppressed row and is done for the day', function () {
    $this->mock(GetGridpointForecastData::class)->shouldReceive('__invoke')->andReturn([]);
    $this->mock(EvaluateThresholdAlert::class)->shouldReceive('__invoke')->andReturn(['value' => 20.0, 'at' => now()]);
    $rule = heldRule(['category' => 'threshold', 'delivery_time' => '01:00'], NotificationChannel::factory()->for($this->user)->email()->create());

    $this->artisan('alerts:dispatch-scheduled')->assertSuccessful();

    expect(DeliveryLog::where('alert_rule_id', $rule->id)->sole()->status)->toBe('suppressed')
        ->and($rule->refresh()->last_scheduled_run_on)->not->toBeNull();
    Queue::assertNotPushed(DeliverScheduledAlert::class);
});

test('a daily summary sends even with a schedule on the row', function () {
    $rule = heldRule(['category' => 'daily_summary', 'delivery_time' => '01:00'], NotificationChannel::factory()->for($this->user)->email()->create());
    $this->mock(BuildDailySummaryMessage::class)->shouldReceive('__invoke')->andReturn('Sunny');

    $this->artisan('alerts:dispatch-scheduled')->assertSuccessful();

    Queue::assertPushed(DeliverScheduledAlert::class, 1);
    expect(DeliveryLog::count())->toBe(0);
});

test('a held strike does not delay the first alert after the hold ends', function () {
    $rule = heldRule(['category' => 'lightning', 'radius_miles' => 10], NotificationChannel::factory()->for($this->user)->email()->create());
    // 06:59 in Chicago, a minute before the quiet night ends.
    $this->travelTo(Carbon::parse('2027-01-05 12:59:00', 'UTC'));
    heldStrike();
    heldStrike();

    expect(DeliveryLog::where('alert_rule_id', $rule->id)->count())->toBe(1);
    Queue::assertNotPushed(DeliverScheduledAlert::class);

    $this->travel(2)->minutes();
    heldStrike();
    heldStrike();

    Queue::assertPushed(DeliverScheduledAlert::class, 1);
});
