<?php

use App\Actions\Alerts\SaveAlertRule;
use App\Actions\Weather\MatchWeatherAlertRules;
use App\Enums\ScheduleType;
use App\Jobs\DeliverWeatherAlert;
use App\Models\AlertRule;
use App\Models\AlertSchedule;
use App\Models\DeliveryLog;
use App\Models\IngestedProduct;
use App\Models\Location;
use App\Models\NotificationChannel;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/** The quiet columns the migration drops, put back for the length of one test (PostgreSQL rolls DDL back). */
function withQuietColumns(): void
{
    Schema::table('alert_rules', function (Blueprint $table) {
        $table->time('quiet_hours_start')->nullable();
        $table->time('quiet_hours_end')->nullable();
    });
}

function quietRule(User $user, ?string $start, ?string $end): AlertRule
{
    $rule = AlertRule::factory()->for($user)->create();
    DB::table('alert_rules')->where('id', $rule->id)->update(['quiet_hours_start' => $start, 'quiet_hours_end' => $end]);

    return $rule;
}

test('each quiet window becomes one shared quiet schedule per subscriber, with tornado warnings held', function () {
    withQuietColumns();
    [$first, $second] = User::factory()->count(2)->create();
    $rules = [quietRule($first, '22:00', '07:00'), quietRule($first, '22:00', '07:00'), quietRule($second, '22:00', '07:00')];

    AlertSchedule::fromQuietWindows();

    $schedule = $first->alertSchedules()->sole();
    expect($schedule->name)->toBe('Quiet 22:00-07:00')
        ->and($schedule->type)->toBe(ScheduleType::Quiet)
        ->and($schedule->send_tornado_warnings)->toBeFalse()
        ->and($schedule->days)->toHaveCount(7)
        ->and($schedule->days[3])->toEqual(['mode' => 'hours', 'start' => '22:00', 'end' => '07:00'])
        ->and($rules[0]->refresh()->alert_schedule_id)->toBe($schedule->id)
        ->and($rules[1]->refresh()->alert_schedule_id)->toBe($schedule->id)
        ->and($rules[2]->refresh()->alert_schedule_id)->toBe($second->alertSchedules()->sole()->id);
});

test('a window that never held anything makes no schedule', function (?string $start, ?string $end) {
    withQuietColumns();
    $rule = quietRule(User::factory()->create(), $start, $end);

    AlertSchedule::fromQuietWindows();

    expect(AlertSchedule::count())->toBe(0)->and($rule->refresh()->alert_schedule_id)->toBeNull();
})->with([['08:00', '08:00'], ['22:00', null], [null, '07:00']]);

function scheduleSave(User $user, array $data, ?AlertRule $rule = null): AlertRule
{
    return app(SaveAlertRule::class)($user, [
        'category' => 'lightning', 'location_id' => Location::factory()->for($user)->create()->id, 'radius_miles' => 24,
        'channel_ids' => [NotificationChannel::factory()->for($user)->create()->id], ...$data,
    ], $rule);
}

test('saving keeps the schedule unless told otherwise, and null means always', function () {
    $user = User::factory()->create();
    $schedule = AlertSchedule::factory()->for($user)->create();
    $rule = scheduleSave($user, ['alert_schedule_id' => $schedule->id]);

    expect($rule->alert_schedule_id)->toBe($schedule->id)
        ->and(scheduleSave($user, [], $rule)->alert_schedule_id)->toBe($schedule->id)
        ->and(scheduleSave($user, ['alert_schedule_id' => null], $rule)->alert_schedule_id)->toBeNull();
});

test('another subscriber\'s schedule is refused', function () {
    $user = User::factory()->create();

    expect(fn () => scheduleSave($user, ['alert_schedule_id' => AlertSchedule::factory()->create()->id]))
        ->toThrow(ValidationException::class)
        ->and(AlertRule::count())->toBe(0);
});

test('a timed report stores no schedule', function () {
    $user = User::factory()->create();
    $schedule = AlertSchedule::factory()->for($user)->create();

    $rule = scheduleSave($user, ['category' => 'daily_summary', 'delivery_time' => '07:00', 'alert_schedule_id' => $schedule->id]);

    expect($rule->alert_schedule_id)->toBeNull();
});

test('a tornado warning gets through a schedule that says so, and only then', function (bool $send, int $delivered) {
    Queue::fake();
    $this->travelTo('2027-01-05 08:00:00'); // 02:00 in Chicago
    $product = Product::where('code', 'TO.W')->sole();
    $schedule = AlertSchedule::factory()->create(['send_tornado_warnings' => $send]);
    // Nationwide: no place, so the profile timezone decides.
    $rule = AlertRule::factory()->for($schedule->user)->create(['category' => 'weather_alerts', 'matching_mode' => 'nationwide', 'alert_schedule_id' => $schedule->id]);
    $rule->products()->attach($product);
    $rule->notificationChannels()->attach(NotificationChannel::factory()->for($schedule->user)->create());
    $ingested = IngestedProduct::withoutEvents(fn () => IngestedProduct::factory()->create([
        'product_id' => $product->id, 'vtec_phenomenon' => 'TO', 'vtec_significance' => 'W', 'vtec_action' => 'NEW',
    ]));

    (new MatchWeatherAlertRules)($ingested);

    Queue::assertPushed(DeliverWeatherAlert::class, $delivered);
    expect(DeliveryLog::where('status', 'suppressed')->count())->toBe(1 - $delivered);
})->with([[true, 1], [false, 0]]);

test('a timed report\'s window is not converted, since it never held anything', function () {
    withQuietColumns();
    $rule = quietRule(User::factory()->create(), '22:00', '07:00');
    DB::table('alert_rules')->where('id', $rule->id)->update(['category' => 'daily_summary']);

    AlertSchedule::fromQuietWindows();

    expect(AlertSchedule::count())->toBe(0)->and($rule->refresh()->alert_schedule_id)->toBeNull();
});
