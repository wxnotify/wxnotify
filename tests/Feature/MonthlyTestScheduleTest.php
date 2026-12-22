<?php

use App\Actions\MonthlyTests\CheckSevereWeatherRisk;
use App\Actions\MonthlyTests\MonthlyTestSchedule;
use App\Enums\SevereWeatherRisk;
use App\Models\Location;
use App\Models\User;
use App\Settings\GeneralSettings;
use Carbon\CarbonImmutable;

function monthlyTestInstant(string $timezone, string $now, string $time = '10:00'): ?string
{
    $user = User::factory()->create(['timezone' => $timezone]);
    $user->forceFill(['monthly_test_time' => $time])->save();

    return app(MonthlyTestSchedule::class)($user, CarbonImmutable::parse($now, 'UTC'))?->format('Y-m-d H:i e');
}

/** @return array<string, mixed> an outlook whose one area covers latitude 38-40, longitude -96 to -94 */
function monthlyTestOutlook(string $label): array
{
    $square = ['type' => 'Polygon', 'coordinates' => [[[-96, 38], [-94, 38], [-94, 40], [-96, 40], [-96, 38]]]];

    return ['day_1' => ['layers' => ['cat' => [['label' => $label, 'geometry' => $square]]]]];
}

function monthlyTestUser(string $threshold = 'slight'): User
{
    $user = User::factory()->create(['timezone' => 'America/Chicago']);
    $user->forceFill(['monthly_test_risk' => $threshold])->save();

    return $user;
}

test('the instant is the first chosen weekday of the month at the account time', function () {
    expect(monthlyTestInstant('America/Chicago', '2027-01-20 12:00'))->toBe('2027-01-05 10:00 America/Chicago')
        ->and(monthlyTestInstant('America/Chicago', '2027-06-20 12:00'))->toBe('2027-06-01 10:00 America/Chicago');

    $settings = app(GeneralSettings::class);
    $settings->monthly_test_weekday = 4;
    $settings->save();

    expect(monthlyTestInstant('America/Chicago', '2027-01-20 12:00'))->toBe('2027-01-07 10:00 America/Chicago');
});

test('the month is the account month, not the UTC month', function () {
    expect(monthlyTestInstant('Pacific/Auckland', '2027-01-31 20:00'))->toBe('2027-02-02 10:00 Pacific/Auckland');
});

test('the wall-clock time is kept in a month with a DST change', function () {
    expect(monthlyTestInstant('America/Chicago', '2027-03-20 12:00', '02:30'))->toBe('2027-03-02 02:30 America/Chicago')
        ->and(monthlyTestInstant('America/Chicago', '2027-11-20 12:00', '01:30'))->toBe('2027-11-02 01:30 America/Chicago');
});

test('an account with no timezone has no instant', function () {
    $user = User::factory()->create(['timezone' => null]);

    expect(app(MonthlyTestSchedule::class)($user, CarbonImmutable::now()))->toBeNull();
});

test('a place in an area at or above the threshold is severe, below it is clear', function (string $label, string $threshold, SevereWeatherRisk $expected) {
    $user = monthlyTestUser($threshold);
    Location::factory()->for($user)->withFix(39, -95)->create();

    expect(app(CheckSevereWeatherRisk::class)($user, monthlyTestOutlook($label)))->toBe($expected);
})->with([
    ['MRGL', 'slight', SevereWeatherRisk::Clear],
    ['SLGT', 'slight', SevereWeatherRisk::Severe],
    ['HIGH', 'slight', SevereWeatherRisk::Severe],
    ['SLGT', 'enhanced', SevereWeatherRisk::Clear],
    ['MRGL', 'marginal', SevereWeatherRisk::Severe],
    ['TSTM', 'marginal', SevereWeatherRisk::Clear],
]);

test('any one place in the area is enough', function () {
    $user = monthlyTestUser();
    Location::factory()->for($user)->withFix(45, -80)->create();
    Location::factory()->for($user)->withFix(39, -95)->create();

    expect(app(CheckSevereWeatherRisk::class)($user, monthlyTestOutlook('SLGT')))->toBe(SevereWeatherRisk::Severe);
});

test('missing Day 1 data is unknown', function (array $outlooks) {
    $user = monthlyTestUser();
    Location::factory()->for($user)->withFix(39, -95)->create();

    expect(app(CheckSevereWeatherRisk::class)($user, $outlooks))->toBe(SevereWeatherRisk::Unknown);
})->with([
    'nothing' => [[]],
    'a failed day' => [['day_1' => null]],
    'no categorical layer' => [['day_1' => ['layers' => []]]],
]);

test('an outlook with no risk areas is clear', function () {
    $user = monthlyTestUser();
    Location::factory()->for($user)->withFix(39, -95)->create();

    expect(app(CheckSevereWeatherRisk::class)($user, ['day_1' => ['layers' => ['cat' => []]]]))->toBe(SevereWeatherRisk::Clear);
});

test('an account with no located places is clear, whatever the outlook', function () {
    expect(app(CheckSevereWeatherRisk::class)(monthlyTestUser(), monthlyTestOutlook('HIGH')))->toBe(SevereWeatherRisk::Clear)
        ->and(app(CheckSevereWeatherRisk::class)(monthlyTestUser(), []))->toBe(SevereWeatherRisk::Clear);
});
