<?php

use App\Actions\Account\CancelAccountDeletion;
use App\Actions\Weather\FetchSpcOutlooks;
use App\Enums\MonthlyTestResult;
use App\Jobs\SendMonthlyTest;
use App\Models\DeliveryLog;
use App\Models\Location;
use App\Models\NotificationChannel;
use App\Models\User;
use App\Settings\GeneralSettings;
use App\Support\Delivery\ChannelDispatcher;
use App\Support\Delivery\DeliveryResult;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Queue;

// First Tuesday of January 2027, 10:00 in America/Chicago.
const MONTHLY_TEST_AT = '2027-01-05 16:00:00';

/** @param array<string, mixed>|null $outlooks null means a quiet day */
function monthlyTestOutlooks(?array $outlooks = null): void
{
    $mock = Mockery::mock(FetchSpcOutlooks::class);
    $mock->shouldReceive('__invoke')->andReturn($outlooks ?? ['day_1' => ['layers' => ['cat' => []]]]);
    app()->instance(FetchSpcOutlooks::class, $mock);
}

function monthlyTestStorm(): array
{
    $square = ['type' => 'Polygon', 'coordinates' => [[[-96, 38], [-94, 38], [-94, 40], [-96, 40], [-96, 38]]]];

    return ['day_1' => ['layers' => ['cat' => [['label' => 'HIGH', 'geometry' => $square]]]]];
}

function monthlyTestChannel(array $userAttributes = [], array $channelAttributes = []): NotificationChannel
{
    $user = User::factory()->create(['timezone' => 'America/Chicago']);
    $user->forceFill($userAttributes)->save();

    $channel = NotificationChannel::factory()->monthlyTest()->for($user)->create(['label' => 'Home email']);
    $channel->forceFill($channelAttributes)->save();

    return $channel;
}

function monthlyTestRun(int $minutesAfter = 0): void
{
    test()->travelTo(Carbon::parse(MONTHLY_TEST_AT, 'UTC')->addMinutes($minutesAfter));
    test()->artisan('tests:dispatch-monthly')->assertSuccessful();
}

beforeEach(function () {
    Queue::fake();
    monthlyTestOutlooks();
});

test('a due channel is claimed and queued once, however often the command runs', function () {
    $channel = monthlyTestChannel();

    monthlyTestRun();
    monthlyTestRun();
    monthlyTestRun(15);

    Queue::assertPushed(SendMonthlyTest::class, 1);
    // Behind every alert: the workers read `broadcasts` after `deliveries` and `default`.
    Queue::assertPushedOn('broadcasts', SendMonthlyTest::class);
    expect($channel->refresh()->monthly_test_result)->toBe(MonthlyTestResult::Sending)
        ->and($channel->monthly_test_period)->toBe('2027-01');
});

test('nothing happens before the instant', function () {
    $channel = monthlyTestChannel();

    monthlyTestRun(-1);

    Queue::assertNothingPushed();
    expect($channel->refresh()->monthly_test_result)->toBeNull();
});

test('a run more than 30 minutes late records the skip and sends nothing', function (int $minutesAfter) {
    $channel = monthlyTestChannel();

    monthlyTestRun($minutesAfter);

    Queue::assertNothingPushed();
    expect($channel->refresh()->monthly_test_result)->toBe(MonthlyTestResult::SkippedUnavailable);
})->with(['31 minutes' => 31, 'two days' => 2880]);

test('30 minutes late is still on time', function () {
    monthlyTestChannel();

    monthlyTestRun(30);

    Queue::assertPushed(SendMonthlyTest::class, 1);
});

test('severe weather skips every channel of that account only', function () {
    $first = monthlyTestChannel();
    Location::factory()->for($first->user)->withFix(39, -95)->create();
    $second = NotificationChannel::factory()->monthlyTest()->for($first->user)->create();
    $elsewhere = monthlyTestChannel();
    Location::factory()->for($elsewhere->user)->withFix(45, -80)->create();
    monthlyTestOutlooks(monthlyTestStorm());

    monthlyTestRun();

    expect($first->refresh()->monthly_test_result)->toBe(MonthlyTestResult::SkippedSevereWeather)
        ->and($second->refresh()->monthly_test_result)->toBe(MonthlyTestResult::SkippedSevereWeather);
    Queue::assertPushed(SendMonthlyTest::class, 1);
});

test('an outlook that cannot be checked skips at once and is not retried', function () {
    $channel = monthlyTestChannel();
    Location::factory()->for($channel->user)->withFix(39, -95)->create();
    monthlyTestOutlooks(['day_1' => null]);

    monthlyTestRun();
    monthlyTestOutlooks();
    monthlyTestRun(15);

    expect($channel->refresh()->monthly_test_result)->toBe(MonthlyTestResult::SkippedOutlookUnavailable);
    Queue::assertNothingPushed();
});

test('a change after the instant records nothing', function (Closure $change) {
    $channel = monthlyTestChannel();
    $change($channel);

    monthlyTestRun(45);

    expect($channel->refresh()->monthly_test_result)->toBeNull();
    Queue::assertNothingPushed();
})->with([
    'opting in' => fn (NotificationChannel $channel) => $channel->forceFill(['monthly_test_enabled_at' => Carbon::parse(MONTHLY_TEST_AT, 'UTC')->addMinute()])->save(),
    'changing the time or threshold' => fn (NotificationChannel $channel) => $channel->user->forceFill(['monthly_test_settings_changed_at' => Carbon::parse(MONTHLY_TEST_AT, 'UTC')->addMinute()])->save(),
    'a timezone change' => function (NotificationChannel $channel): void {
        test()->travelTo(Carbon::parse(MONTHLY_TEST_AT, 'UTC')->addMinute());
        $channel->user->update(['timezone' => 'America/New_York']);
    },
    'a cancelled account deletion' => function (NotificationChannel $channel): void {
        $channel->user->forceFill(['deletion_requested_at' => Carbon::parse(MONTHLY_TEST_AT, 'UTC')->subDays(2)])->saveQuietly();
        test()->travelTo(Carbon::parse(MONTHLY_TEST_AT, 'UTC')->addMinute());
        app(CancelAccountDeletion::class)($channel->user);
    },
    'a weekday change by staff' => function (): void {
        $settings = app(GeneralSettings::class);
        $settings->monthly_test_weekday_changed_at = Carbon::parse(MONTHLY_TEST_AT, 'UTC')->addMinute()->toIso8601String();
        $settings->save();
    },
]);

test('an unverified channel records Not sent with the reason', function () {
    $channel = monthlyTestChannel(channelAttributes: ['verified_at' => null]);

    monthlyTestRun();

    expect($channel->refresh()->monthly_test_result)->toBe(MonthlyTestResult::NotSent)
        ->and($channel->monthly_test_detail)->not->toBeEmpty();
    Queue::assertNothingPushed();
});

test('a disabled channel, an account being deleted and an account with no timezone are left alone', function () {
    $disabled = monthlyTestChannel(channelAttributes: ['monthly_test_enabled' => false]);
    $deleting = monthlyTestChannel(['deletion_requested_at' => now()]);
    $noTimezone = monthlyTestChannel(['timezone' => null]);

    monthlyTestRun();

    Queue::assertNothingPushed();
    foreach ([$disabled, $deleting, $noTimezone] as $channel) {
        expect($channel->refresh()->monthly_test_result)->toBeNull();
    }
});

test('next month sends again', function () {
    monthlyTestChannel();

    monthlyTestRun();
    test()->travelTo(Carbon::parse('2027-02-02 16:00:00', 'UTC'));
    $this->artisan('tests:dispatch-monthly');

    Queue::assertPushed(SendMonthlyTest::class, 2);
});

function monthlyTestJob(NotificationChannel $channel, int $minutesToDeadline = 30): SendMonthlyTest
{
    $channel->forceFill(['monthly_test_period' => '2027-01', 'monthly_test_result' => MonthlyTestResult::Sending])->save();

    return new SendMonthlyTest($channel->id, '2027-01', now()->addMinutes($minutesToDeadline)->toIso8601String());
}

test('the job sends the fixed message as a test and records Sent', function () {
    $channel = monthlyTestChannel();
    $this->mock(ChannelDispatcher::class)->shouldReceive('send')->once()->withArgs(fn (NotificationChannel $sent, string $body, string $title, array $meta): bool => $sent->is($channel)
        && $body === 'This is a monthly test from WxNotify. There is no weather hazard. If you received this, "Home email" is working.'
        && $title === 'WxNotify monthly test'
        && $meta === ['type' => 'test'])->andReturn(DeliveryResult::delivered());

    app()->call([monthlyTestJob($channel), 'handle']);

    expect($channel->refresh()->monthly_test_result)->toBe(MonthlyTestResult::Sent)
        ->and(DeliveryLog::count())->toBe(0);
});

test('a refused or throwing send records Failed', function (Closure $behaviour) {
    $channel = monthlyTestChannel();
    $behaviour($this->mock(ChannelDispatcher::class));

    app()->call([monthlyTestJob($channel), 'handle']);

    expect($channel->refresh()->monthly_test_result)->toBe(MonthlyTestResult::Failed);
})->with([
    'refused' => fn ($mock) => $mock->shouldReceive('send')->once()->andReturn(DeliveryResult::failed('no')),
    'throwing' => fn ($mock) => $mock->shouldReceive('send')->once()->andThrow(new RuntimeException('secret-token')),
]);

test('a job that waited past its deadline sends nothing', function () {
    $channel = monthlyTestChannel();
    $this->mock(ChannelDispatcher::class)->shouldNotReceive('send');

    app()->call([monthlyTestJob($channel, -1), 'handle']);

    expect($channel->refresh()->monthly_test_result)->toBe(MonthlyTestResult::SkippedUnavailable);
});

test('a job run a second time sends nothing more', function () {
    $channel = monthlyTestChannel();
    $this->mock(ChannelDispatcher::class)->shouldReceive('send')->once()->andReturn(DeliveryResult::delivered());
    $job = monthlyTestJob($channel);

    app()->call([$job, 'handle']);
    app()->call([$job, 'handle']);
});

test('the command is scheduled every fifteen minutes', function () {
    Artisan::call('schedule:list'); // boots the console application, which registers the schedule

    $event = collect(app(Schedule::class)->events())->first(fn ($event): bool => str_contains((string) $event->command, 'tests:dispatch-monthly'));

    expect($event?->expression)->toBe('*/15 * * * *');
});
