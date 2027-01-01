<?php

use App\Actions\Weather\MatchWeatherAlertRules;
use App\Enums\OutlookGraphicStatus;
use App\Enums\Tier;
use App\Jobs\DeliverWeatherAlert;
use App\Models\AlertRule;
use App\Models\AlertSchedule;
use App\Models\DeliveryLog;
use App\Models\IngestedProduct;
use App\Models\NotificationChannel;
use App\Models\OutlookGraphic;
use App\Models\OutlookGraphicHold;
use App\Models\Product;
use App\Models\User;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

/** A nationwide rule on the Day 1 outlook, with one channel. */
function oghRule(bool $waits = true, array $attributes = []): AlertRule
{
    $user = User::factory()->create(['tier_override' => Tier::Plus, 'timezone' => 'America/Chicago']);
    $rule = AlertRule::factory()->for($user)->create([
        'category' => 'spc_wpc', 'matching_mode' => 'nationwide', 'location_id' => null, ...$attributes,
    ]);
    $rule->products()->attach(oghProduct()->id, ['wait_for_graphic' => $waits]);
    $rule->notificationChannels()->attach(NotificationChannel::factory()->for($user)->create());

    return $rule;
}

function oghProduct(): Product
{
    return Product::where('code', 'SPC.OUTLOOK')->sole();
}

/** An outlook text with its wanted graphic, matched against the rules once. */
function oghArrives(OutlookGraphicStatus $status = OutlookGraphicStatus::Waiting): IngestedProduct
{
    $bulletin = IngestedProduct::withoutEvents(fn () => IngestedProduct::factory()->create([
        'product_id' => oghProduct()->id, 'awipsid' => 'swody1', 'received_at' => now(),
    ]));
    OutlookGraphic::create([
        'ingested_product_id' => $bulletin->id, 'key' => 'day1', 'status' => $status, 'issued_at' => now(),
        'alerts_wait_until' => now()->addMinutes(20), 'check_until' => now()->addMinutes(140),
    ]);
    app(MatchWeatherAlertRules::class)($bulletin);

    return $bulletin;
}

function oghCheck(): void
{
    test()->artisan('outlook:check-graphics')->assertSuccessful();
}

beforeEach(function () {
    Queue::fake();
    Http::fake(['*' => Http::response('', 500)]);
    $this->travelTo(Carbon::parse('2027-01-01 20:05:00', 'UTC'));
});

it('holds the alert of a rule that waits for the graphic', function () {
    oghRule();

    oghArrives();

    Queue::assertNothingPushed();
    expect(OutlookGraphicHold::count())->toBe(1);
});

it('sends at once when the rule does not wait, or the graphic is already settled', function (bool $waits, OutlookGraphicStatus $status) {
    oghRule($waits);

    oghArrives($status);

    Queue::assertPushed(DeliverWeatherAlert::class, 1);
    expect(OutlookGraphicHold::count())->toBe(0);
})->with([
    'not waiting' => [false, OutlookGraphicStatus::Waiting],
    'already ready' => [true, OutlookGraphicStatus::Ready],
    'given up' => [true, OutlookGraphicStatus::GaveUp],
]);

it('releases a held alert once the graphic is ready', function () {
    oghRule();
    $bulletin = oghArrives();
    oghCheck();
    Queue::assertNothingPushed();

    $bulletin->outlookGraphic->update(['status' => OutlookGraphicStatus::Ready]);
    oghCheck();

    Queue::assertPushed(DeliverWeatherAlert::class, 1);
    expect(OutlookGraphicHold::count())->toBe(0);
});

it('releases a held alert after 20 minutes without one', function () {
    oghRule();
    oghArrives();

    $this->travel(19)->minutes();
    oghCheck();
    Queue::assertNothingPushed();

    $this->travel(1)->minutes();
    oghCheck();
    Queue::assertPushed(DeliverWeatherAlert::class, 1);
});

it('records it as held when a quiet schedule covers the release time', function () {
    $this->travelTo(Carbon::parse('2027-01-01 03:50:00', 'UTC'));
    $rule = oghRule();
    $schedule = AlertSchedule::factory()->quiet()->hours('22:00', '07:00')->for($rule->user)->create();
    $rule->update(['alert_schedule_id' => $schedule->id]);
    oghArrives();
    expect(DeliveryLog::count())->toBe(0);

    $this->travel(20)->minutes();
    oghCheck();

    Queue::assertNotPushed(DeliverWeatherAlert::class);
    expect(DeliveryLog::sole()->status)->not->toBe('success')->and(OutlookGraphicHold::count())->toBe(0);
});

it('sends one alert when the outlook is matched twice while held', function () {
    oghRule();
    $bulletin = oghArrives();
    app(MatchWeatherAlertRules::class)($bulletin);
    expect(OutlookGraphicHold::count())->toBe(1);

    $bulletin->outlookGraphic->update(['status' => OutlookGraphicStatus::Ready]);
    oghCheck();

    Queue::assertPushed(DeliverWeatherAlert::class, 1);
});

it('sends nothing for a rule or channel removed while held', function (Closure $remove) {
    $rule = oghRule();
    oghArrives();
    $remove($rule);

    $this->travel(20)->minutes();
    oghCheck();

    Queue::assertNothingPushed();
    expect(OutlookGraphicHold::count())->toBe(0);
})->with([
    'rule deleted' => [fn (AlertRule $rule) => $rule->delete()],
    'channel deleted' => [fn (AlertRule $rule) => $rule->notificationChannels->first()->delete()],
    'channel taken off the rule' => [fn (AlertRule $rule) => $rule->notificationChannels()->detach()],
]);

it('hands a deactivated rule to delivery, which logs it as skipped', function () {
    $rule = oghRule();
    $schedule = AlertSchedule::factory()->quiet()->hours('00:00', '23:59')->for($rule->user)->create();
    oghArrives();
    $rule->update(['is_active' => false, 'alert_schedule_id' => $schedule->id]);

    $this->travel(20)->minutes();
    oghCheck();

    Queue::assertPushed(DeliverWeatherAlert::class, 1);
});

it('sends an overdue alert before waiting on SPC', function () {
    oghRule();
    $bulletin = oghArrives();
    $bulletin->update(['text' => "Valid 012000Z - 021200Z\n"]);
    $sentWhenAsked = null;
    Http::swap(new Factory);
    Http::fake(function () use (&$sentWhenAsked) {
        $sentWhenAsked ??= Queue::pushed(DeliverWeatherAlert::class)->count();

        return Http::response('', 500);
    });

    $this->travel(20)->minutes();
    oghCheck();

    expect($sentWhenAsked)->toBe(1);
});
