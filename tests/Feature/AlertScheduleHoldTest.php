<?php

use App\Actions\Schedules\IsHeldBySchedule;
use App\Actions\Schedules\IsTornadoWarning;
use App\Models\AlertRule;
use App\Models\AlertSchedule;
use App\Models\IngestedProduct;
use App\Models\IngestedProductSegment;
use App\Models\Location;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

const SCHEDULE_ZONE = 'America/Chicago';

function scheduleRule(?AlertSchedule $schedule, ?User $user = null): AlertRule
{
    $user ??= $schedule?->user ?? User::factory()->create(['timezone' => SCHEDULE_ZONE]);

    return AlertRule::factory()->for($user)->create(['alert_schedule_id' => $schedule?->id]);
}

/** Held at this wall-clock time in the rule owner's (or the given location's) timezone? */
function scheduleHeld(AlertRule $rule, string $local, ?Location $location = null, bool $tornado = false, string $zone = SCHEDULE_ZONE): bool
{
    test()->travelTo(Carbon::parse($local, $zone));

    return app(IsHeldBySchedule::class)($rule->refresh(), $location, $tornado);
}

test('an active schedule notifies only inside its hours, start included and end excluded', function (string $local, bool $held) {
    $rule = scheduleRule(AlertSchedule::factory()->active()->hours('08:00', '17:00', [1, 2, 3, 4, 5])->create());

    expect(scheduleHeld($rule, $local))->toBe($held);
})->with([
    // 2027-01-04 is a Monday.
    'before' => ['2027-01-04 07:59', true],
    'at the start' => ['2027-01-04 08:00', false],
    'last minute' => ['2027-01-04 16:59', false],
    'at the end' => ['2027-01-04 17:00', true],
    'a day that is off' => ['2027-01-09 12:00', true],
]);

test('a quiet schedule holds inside its hours, over midnight', function (string $local, bool $held) {
    $rule = scheduleRule(AlertSchedule::factory()->quiet()->hours('22:00', '07:00')->create());

    expect(scheduleHeld($rule, $local))->toBe($held);
})->with([
    'evening' => ['2027-01-04 23:00', true],
    'early' => ['2027-01-05 06:59', true],
    'at the end' => ['2027-01-05 07:00', false],
    'afternoon' => ['2027-01-05 15:00', false],
]);

test('a range past midnight belongs to the day it starts on', function () {
    // Sunday only: covers early Monday, and Monday being off does not erase it.
    $rule = scheduleRule(AlertSchedule::factory()->quiet()->hours('22:00', '07:00', [7])->create());

    expect(scheduleHeld($rule, '2027-01-04 02:00'))->toBeTrue()
        ->and(scheduleHeld($rule, '2027-01-05 02:00'))->toBeFalse()
        ->and(scheduleHeld($rule, '2027-01-03 02:00'))->toBeFalse();
});

test('all day and off mean the opposite for the two types', function () {
    $days = AlertSchedule::factory()->make()->days;
    $days = array_replace($days, [1 => ['mode' => 'all_day'], 2 => ['mode' => 'off']]);
    $active = scheduleRule(AlertSchedule::factory()->active()->create(['days' => $days]));
    $quiet = scheduleRule(AlertSchedule::factory()->quiet()->create(['days' => $days]));

    expect(scheduleHeld($active, '2027-01-04 12:00'))->toBeFalse()
        ->and(scheduleHeld($quiet, '2027-01-04 12:00'))->toBeTrue()
        ->and(scheduleHeld($active, '2027-01-05 12:00'))->toBeTrue()
        // Monday's all day does not spill into Tuesday.
        ->and(scheduleHeld($quiet, '2027-01-05 12:00'))->toBeFalse();
});

test('wall-clock hours apply on the days the clocks change', function (string $utc, bool $held) {
    $rule = scheduleRule(AlertSchedule::factory()->quiet()->hours('01:00', '03:00')->create());
    test()->travelTo(Carbon::parse($utc, 'UTC'));

    expect(app(IsHeldBySchedule::class)($rule, null))->toBe($held);
})->with([
    // 2027-03-14: 01:30 CST, then the clocks jump from 02:00 to 03:00 CDT.
    'spring, inside' => ['2027-03-14 07:30', true],
    'spring, after the jump' => ['2027-03-14 08:00', false],
    // 2027-11-07: 01:30 happens twice, both inside.
    'autumn, first' => ['2027-11-07 06:30', true],
    'autumn, second' => ['2027-11-07 07:30', true],
]);

test('the matched place timezone beats the profile, which is the fallback', function () {
    $rule = scheduleRule(AlertSchedule::factory()->quiet()->hours('22:00', '07:00')->create());
    $newYork = Location::factory()->for($rule->user)->create(['timezone' => 'America/New_York']);

    // 21:30 in Chicago is 22:30 in New York.
    expect(scheduleHeld($rule, '2027-01-04 21:30', $newYork))->toBeTrue()
        ->and(scheduleHeld($rule, '2027-01-04 21:30'))->toBeFalse();
});

test('with no timezone at all, or no schedule, nothing is held', function () {
    $user = User::factory()->create(['timezone' => null]);
    $noZone = scheduleRule(AlertSchedule::factory()->for($user)->quiet()->hours('00:00', '23:59')->create(), $user);

    expect(scheduleHeld($noZone, '2027-01-04 12:00'))->toBeFalse()
        ->and(scheduleHeld(scheduleRule(null), '2027-01-04 12:00'))->toBeFalse();
});

test('a tornado warning gets through only when the schedule says so', function () {
    $through = scheduleRule(AlertSchedule::factory()->active()->hours('08:00', '17:00')->create(['send_tornado_warnings' => true]));
    $blocked = scheduleRule(AlertSchedule::factory()->active()->hours('08:00', '17:00')->create(['send_tornado_warnings' => false]));

    expect(scheduleHeld($through, '2027-01-04 02:00', tornado: true))->toBeFalse()
        ->and(scheduleHeld($through, '2027-01-04 02:00'))->toBeTrue()
        ->and(scheduleHeld($blocked, '2027-01-04 02:00', tornado: true))->toBeTrue();
});

function scheduleSegment(IngestedProduct $product, string $phenomenon, string $significance, string $action): IngestedProductSegment
{
    return IngestedProductSegment::factory()->for($product, 'ingestedProduct')->create([
        'position' => $product->segments()->count(),
        'vtec_phenomenon' => $phenomenon, 'vtec_significance' => $significance, 'vtec_action' => $action,
    ]);
}

test('a tornado warning is new or still in effect', function (string $phenomenon, string $significance, string $action, bool $expected) {
    $product = IngestedProduct::factory()->create();
    $segment = scheduleSegment($product, $phenomenon, $significance, $action);

    expect(app(IsTornadoWarning::class)($product, collect([$segment])))->toBe($expected);
})->with([
    ['TO', 'W', 'NEW', true],
    ['TO', 'W', 'CON', true],
    ['TO', 'W', 'EXA', true],
    ['TO', 'W', 'CAN', false],
    ['TO', 'W', 'EXP', false],
    ['TO', 'W', 'UPG', false],
    ['TO', 'A', 'NEW', false],
    ['SV', 'W', 'NEW', false],
]);

test('with no matched segments every segment of the bulletin counts, else its own codes', function () {
    $product = IngestedProduct::factory()->create();
    scheduleSegment($product, 'SV', 'W', 'NEW');
    scheduleSegment($product, 'TO', 'W', 'NEW');
    $unsegmented = IngestedProduct::factory()->create(['vtec_phenomenon' => 'TO', 'vtec_significance' => 'W', 'vtec_action' => 'NEW']);

    expect(app(IsTornadoWarning::class)($product, new Collection))->toBeTrue()
        ->and(app(IsTornadoWarning::class)($unsegmented, new Collection))->toBeTrue()
        ->and(app(IsTornadoWarning::class)(IngestedProduct::factory()->create(), new Collection))->toBeFalse();
});
