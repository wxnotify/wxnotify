<?php

use App\Actions\Pipeline\IngestProductText;
use App\Actions\Weather\RenderAlertSubject;
use App\Enums\Tier;
use App\Models\AlertRule;
use App\Models\AlertSchedule;
use App\Models\DeliveryLog;
use App\Models\IngestedProduct;
use App\Models\IngestedProductSegment;
use App\Models\Location;
use App\Models\NotificationChannel;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

/** A bulletin of hand-made segments, made without the observer. */
function astBulletin(array $segments, array $attributes = []): IngestedProduct
{
    $bulletin = IngestedProduct::withoutEvents(fn () => IngestedProduct::factory()->create($attributes));

    foreach ($segments as $position => [$code, $segment]) {
        IngestedProductSegment::factory()->for($bulletin)->forCatalogCode($code)->create([...$segment, 'position' => $position]);
    }

    return $bulletin;
}

/** A nationwide Weather Alerts rule for the given catalog codes, with one channel. */
function astRule(?string $template, array $codes, array $attributes = []): AlertRule
{
    $user = User::factory()->create(['tier_override' => Tier::Plus, 'timezone' => 'America/Chicago']);
    $rule = AlertRule::factory()->for($user)->create([
        'category' => 'weather_alerts', 'matching_mode' => 'nationwide', 'location_id' => null,
        'name' => null, 'custom_subject_template' => $template, ...$attributes,
    ]);
    $rule->products()->attach(Product::whereIn('code', $codes)->pluck('id')->all());
    $rule->notificationChannels()->attach(NotificationChannel::factory()->for($user)->create());

    return $rule;
}

function astWatchExpiration(): string
{
    return <<<'TEXT'
    WWUS63 KEAX 210400
    WCNEAX

    WATCH COUNTY NOTIFICATION
    NATIONAL WEATHER SERVICE KANSAS CITY/PLEASANT HILL MO
    1100 PM CDT TUE AUG 20 2024

    KSC091-121-210415-
    /O.EXP.KEAX.SV.A.0429.000000T0000Z-240821T0400Z/

    THE SEVERE THUNDERSTORM WATCH HAS EXPIRED.

    $$
    TEXT;
}

function astIngest(string $text, string $cccc, string $awipsid): void
{
    app(IngestProductText::class)($text, "test/{$awipsid}.txt", [
        'cccc' => $cccc, 'ttaaii' => 'wwus63', 'awipsid' => $awipsid, 'wmo_ddhhmm' => '210400', 'nwws_id' => '1',
    ]);
}

beforeEach(function () {
    Http::fake();
    Mail::fake();
});

it('adds a word only for an ended event', function (?string $action, string $expected) {
    $segment = IngestedProductSegment::factory()->forCatalogCode('SV.A')->create();
    $segment->vtec_action = $action;

    expect($segment->alertName())->toBe($expected)
        ->and($segment->eventName())->toBe('Severe Thunderstorm Watch');
})->with([
    ['CAN', 'Severe Thunderstorm Watch cancellation'],
    ['EXP', 'Severe Thunderstorm Watch expiration'],
    ['UPG', 'Severe Thunderstorm Watch upgrade'],
    ...array_map(fn (?string $action): array => [$action, 'Severe Thunderstorm Watch'], ['NEW', 'CON', 'EXT', 'EXA', 'EXB', 'COR', 'ROU', null]),
]);

it('keeps both names when one event is both cancelled and continued', function () {
    $bulletin = astBulletin([['TO.W', ['vtec_action' => 'CAN']], ['TO.W', ['vtec_action' => 'CON']]]);

    expect($bulletin->alertNamesFor($bulletin->segments()->with('product')->get()))
        ->toBe(['Tornado Warning cancellation', 'Tornado Warning']);
});

it('names a bulletin without segments by its own action', function () {
    $watch = Product::where('code', 'HU.A')->sole();
    $name = fn (array $attributes): array => astBulletin([], $attributes)->alertNamesFor(collect());

    expect($name(['product_id' => $watch->id, 'vtec_action' => 'CAN']))->toBe(['Hurricane Watch cancellation'])
        ->and($name(['product_id' => $watch->id, 'vtec_action' => null]))->toBe(['Hurricane Watch'])
        ->and($name(['product_id' => null, 'vtec_action' => 'CAN']))->toBe([]);
});

it('delivers a watch expiration with the word in the subject', function (?string $template) {
    astRule($template, ['SV.A']);

    astIngest(astWatchExpiration(), 'keax', 'wcneax');

    expect(DeliveryLog::sole()->subject)->toBe('Severe Thunderstorm Watch expiration');
})->with(['a {product} subject' => '{product}', 'an unnamed alert' => null]);

it('delivers the SVS expiration sample with the word in the subject', function () {
    astRule('{product}', ['SV.W']);

    astIngest(file_get_contents(base_path('database/product_examples/SVS.txt')), 'ktwc', 'svstwc');

    expect(DeliveryLog::sole()->subject)->toBe('Severe Thunderstorm Warning expiration');
});

it('stores the word on an alert held by a schedule', function () {
    $this->freezeTime();
    $this->travelTo(Carbon::parse('2026-07-15 04:00:00 UTC'));
    $rule = astRule('{product}', ['SV.A']);
    $schedule = AlertSchedule::factory()->quiet()->hours('22:00', '07:00')->for($rule->user)->create();
    $rule->update(['alert_schedule_id' => $schedule->id]);

    astIngest(astWatchExpiration(), 'keax', 'wcneax');

    $log = DeliveryLog::sole();
    expect($log->status)->not->toBe('success')
        ->and($log->subject)->toBe('Severe Thunderstorm Watch expiration');
});

/** The subject of "{product} {until}" for a Denver location. */
function astUntilSubject(IngestedProduct $bulletin): string
{
    $location = Location::factory()->create(['timezone' => 'America/Denver']);

    return (new RenderAlertSubject)(astRule('{product} {until}', ['TO.W']), ['Tornado Warning'], $location, $bulletin, $bulletin->segments()->with('product')->get());
}

it('leaves {until} out when every matched event has ended', function () {
    $end = Carbon::parse('2026-07-15 04:00:00 UTC');
    $bulletin = astBulletin([['TO.W', ['vtec_action' => 'EXP', 'vtec_end' => $end]], ['TO.W', ['vtec_action' => 'CAN', 'vtec_end' => $end]]]);

    expect(astUntilSubject($bulletin))->toBe('Tornado Warning');
});

it('takes {until} from the events still in effect', function () {
    $bulletin = astBulletin([
        ['TO.W', ['vtec_action' => 'CAN', 'vtec_end' => Carbon::parse('2026-07-15 06:00:00 UTC')]],
        ['TO.W', ['vtec_action' => 'NEW', 'vtec_end' => Carbon::parse('2026-07-15 04:00:00 UTC')]],
    ]);

    expect(astUntilSubject($bulletin))->toBe('Tornado Warning until 10:00pm MDT 07/14');
});

it('leaves {until} out for an ended bulletin without segments', function () {
    $bulletin = astBulletin([], ['vtec_action' => 'CAN', 'vtec_end' => Carbon::parse('2026-07-15 04:00:00 UTC')]);

    expect(astUntilSubject($bulletin))->toBe('Tornado Warning');
});

/** An SVS that drops one county from a warning: its CAN and CON sections carry the same still-warned polygon. */
function astIngestPartialCancellation(): void
{
    astIngest(file_get_contents(base_path('tests/Fixtures/reading-view/severe-weather-statement.txt')), 'kdvn', 'svsdvn');
}

it('does not call it cancelled for a place still inside the warning polygon', function () {
    $rule = astRule('{product}', ['SV.W'], ['matching_mode' => 'polygon']);
    $rule->locations()->attach(Location::factory()->for($rule->user)->create(['lat' => 41.45, 'lng' => -90.15]));

    astIngestPartialCancellation();

    $log = DeliveryLog::sole();
    expect($log->subject)->toBe('Severe Thunderstorm Warning')
        ->and($log->segments->pluck('vtec_action')->all())->toBe(['CON']);
});

it('still names the cancellation for a rule that covers the whole bulletin', function () {
    astRule('{product}', ['SV.W']);

    astIngestPartialCancellation();

    expect(DeliveryLog::sole()->subject)->toBe('Severe Thunderstorm Warning cancellation + Severe Thunderstorm Warning');
});
