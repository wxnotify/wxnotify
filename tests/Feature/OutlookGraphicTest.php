<?php

use App\Actions\Admin\FactoryReset\WipePipelineData;
use App\Enums\OutlookGraphicStatus;
use App\Jobs\ProcessIngestedProduct;
use App\Models\IngestedProduct;
use App\Models\OutlookGraphic;
use App\Models\Product;
use App\Support\OutlookMapDisk;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

const OG_PNG = "\x89PNG\r\n\x1a\nimage";

/** The catalog product of that code; not every one is seeded in tests. */
function ogProduct(string $code): Product
{
    return Product::where('code', $code)->first() ?? Product::factory()->create(['code' => $code]);
}

/** An outlook text issued at the given DDHHMM, stored without the observer, then processed like any other. */
function ogBulletin(string $code = 'SPC.OUTLOOK', string $awips = 'swody1', string $issued = '012002', string $valid = '012000Z - 021200Z', array $attributes = []): IngestedProduct
{
    $bulletin = IngestedProduct::withoutEvents(fn () => IngestedProduct::factory()->create([
        'product_id' => ogProduct($code)->id,
        'awipsid' => $awips, 'wmo_ddhhmm' => $issued, 'received_at' => now(),
        'text' => "ACUS01 KWNS {$issued}\nSWODY1\nValid {$valid}\n", ...$attributes,
    ]));

    app()->call([new ProcessIngestedProduct($bulletin->id), 'handle']);

    return $bulletin;
}

/** SPC answering with a map for the given period and a picture last changed at the given time. */
function ogSpc(string $valid = '202701012000', string $expire = '202701021200', ?string $modified = '2027-01-01 20:04:00', int $mapStatus = 200, string $issue = '202701012002'): void
{
    Http::fake([
        '*day8otlk*' => Http::response(['features' => [['properties' => ['VALID' => '202701081200', 'EXPIRE' => $expire, 'ISSUE' => $issue]]]], $mapStatus),
        '*.geojson' => Http::response(['features' => [['properties' => ['VALID' => $valid, 'EXPIRE' => $expire, 'ISSUE' => $issue]]]], $mapStatus),
        '*' => Http::response(OG_PNG, 200, array_filter([
            'Content-Type' => 'image/png',
            'Last-Modified' => $modified === null ? null : Carbon::parse($modified, 'UTC')->format('D, d M Y H:i:s').' GMT',
        ])),
    ]);
}

function ogCheck(): void
{
    test()->artisan('outlook:check-graphics')->assertSuccessful();
}

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo(Carbon::parse('2027-01-01 20:05:00', 'UTC'));
});

it('records a wanted graphic for each outlook product', function (string $code, string $awips, string $key) {
    $graphic = ogBulletin($code, $awips)->outlookGraphic;

    expect($graphic->key)->toBe($key)
        ->and($graphic->status)->toBe(OutlookGraphicStatus::Waiting)
        ->and($graphic->alerts_wait_until->equalTo(now()->addMinutes(20)))->toBeTrue()
        ->and($graphic->check_until->equalTo(now()->addMinutes(140)))->toBeTrue();
})->with([
    ['SPC.OUTLOOK', 'swody1', 'day1'], ['DY2', 'swody2', 'day2'], ['DY3', 'swody3', 'day3'], ['D48', 'swod48', 'day48'],
]);

it('records none for a replay, a test product, the areal outline or another product', function (string $code, string $awips, array $attributes) {
    $original = IngestedProduct::withoutEvents(fn () => IngestedProduct::factory()->create());
    $attributes = array_map(fn (mixed $value) => $value === 'original' ? $original->id : $value, $attributes);

    ogBulletin($code, $awips, attributes: $attributes);

    expect(OutlookGraphic::count())->toBe(0);
})->with([
    'replay' => ['SPC.OUTLOOK', 'swody1', ['replay_of_id' => 'original']],
    'test product' => ['SPC.OUTLOOK', 'swody1', ['is_test' => true]],
    'areal outline' => ['SPC.OUTLOOK', 'ptsdy1', []],
    'another product' => ['SPC.MD', 'swomcd', []],
]);

it('stores the graphic whose times match the text', function () {
    $bulletin = ogBulletin();
    ogSpc();

    ogCheck();

    $graphic = $bulletin->outlookGraphic->refresh();
    expect($graphic->status)->toBe(OutlookGraphicStatus::Ready)->and($graphic->mime)->toBe('image/png')
        ->and(OutlookMapDisk::disk()->get($graphic->path))->toBe(OG_PNG);
});

it('refuses a picture that does not belong to the text', function (array $spc) {
    $bulletin = ogBulletin();
    ogSpc(...$spc);

    ogCheck();

    expect($bulletin->outlookGraphic->refresh()->status)->toBe(OutlookGraphicStatus::Waiting);
})->with([
    'another valid period' => [['valid' => '202701011630']],
    'picture from before this issuance' => [['modified' => '2027-01-01 19:51:00']],
    'picture with no time' => [['modified' => null]],
    'map data unavailable' => [['mapStatus' => 500]],
]);

it('matches the days 4-8 period from day 4 to day 8', function () {
    $bulletin = ogBulletin('D48', 'swod48', valid: '041200Z - 091200Z');
    ogSpc('202701041200', '202701091200');

    ogCheck();

    expect($bulletin->outlookGraphic->refresh()->status)->toBe(OutlookGraphicStatus::Ready);
});

it('gives up on an older issuance when a newer one arrives', function () {
    $older = ogBulletin('DY2', 'swody2', '010700', '021200Z - 031200Z');
    $newer = ogBulletin('DY2', 'swody2', '011730', '021200Z - 031200Z');
    ogSpc('202701021200', '202701031200', '2027-01-01 17:35:00', issue: '202701011730');

    ogCheck();

    expect($older->outlookGraphic->refresh()->status)->toBe(OutlookGraphicStatus::GaveUp)
        ->and($older->outlookGraphic->path)->toBeNull()
        ->and($newer->outlookGraphic->refresh()->status)->toBe(OutlookGraphicStatus::Ready);
});

it('does not wait for an issuance older than one already recorded', function () {
    ogBulletin('DY2', 'swody2', '011730', '021200Z - 031200Z');
    $late = ogBulletin('DY2', 'swody2', '010700', '021200Z - 031200Z');

    expect($late->outlookGraphic->status)->toBe(OutlookGraphicStatus::GaveUp);
});

it('gives up after the check window', function () {
    $bulletin = ogBulletin();
    ogSpc();
    $this->travel(141)->minutes();

    ogCheck();

    expect($bulletin->outlookGraphic->refresh()->status)->toBe(OutlookGraphicStatus::GaveUp);
});

it('stays waiting when the file cannot be written', function () {
    $bulletin = ogBulletin();
    ogSpc();
    $disk = Mockery::mock(Filesystem::class);
    $disk->shouldReceive('put')->andReturnFalse();
    Storage::set('local', $disk);

    ogCheck();

    expect($bulletin->outlookGraphic->refresh()->status)->toBe(OutlookGraphicStatus::Waiting);
});

it('removes the stored graphics when a factory reset wipes the pipeline', function () {
    ogBulletin();
    ogSpc();
    ogCheck();

    app(WipePipelineData::class)();

    expect(OutlookGraphic::count())->toBe(0)->and(OutlookMapDisk::disk()->allFiles('outlook-graphics'))->toBe([]);
});

it('refuses the picture of the issuance it corrects', function () {
    $text = "ACUS01 KWNS 012009\nSWODY1\nSPC AC 012007\nValid 012000Z - 021200Z\n...CORRECTED...\n";
    $bulletin = ogBulletin(issued: '012007', attributes: ['text' => $text]);
    ogSpc(modified: '2027-01-01 20:04:00');

    ogCheck();

    expect($bulletin->outlookGraphic->refresh()->status)->toBe(OutlookGraphicStatus::Waiting);
});

it('takes the issue time from the text, not a later header time', function () {
    $text = "ACUS01 KWNS 012005\nSWODY1\nSPC AC 012000\nValid 012000Z - 021200Z\n";
    $bulletin = ogBulletin(issued: '012005', attributes: ['text' => $text]);
    ogSpc(modified: '2027-01-01 20:04:00');

    ogCheck();

    expect($bulletin->outlookGraphic->refresh()->status)->toBe(OutlookGraphicStatus::Ready);
});

it('refuses a Day 2 picture while the map data is from another issuance', function () {
    $bulletin = ogBulletin('DY2', 'swody2', '011737', '021200Z - 031200Z');
    ogSpc('202701021200', '202701031200', '2027-01-01 17:38:00', issue: '202701011730');

    ogCheck();

    expect($bulletin->outlookGraphic->refresh()->status)->toBe(OutlookGraphicStatus::Waiting);
});

it('leaves an outlook given up on while its picture was being fetched', function () {
    $bulletin = ogBulletin();
    Http::fake([
        '*.geojson' => Http::response(['features' => []]),
        '*' => function () use ($bulletin) {
            $bulletin->outlookGraphic()->update(['status' => OutlookGraphicStatus::GaveUp]);

            return Http::response(OG_PNG, 200, ['Content-Type' => 'image/png', 'Last-Modified' => 'Fri, 01 Jan 2027 20:04:00 GMT']);
        },
    ]);

    ogCheck();

    expect($bulletin->outlookGraphic->refresh()->status)->toBe(OutlookGraphicStatus::GaveUp)
        ->and(OutlookMapDisk::disk()->allFiles('outlook-graphics'))->toBe([]);
});
