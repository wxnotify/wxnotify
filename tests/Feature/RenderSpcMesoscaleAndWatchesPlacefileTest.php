<?php

use App\Actions\PlaceFiles\RenderSpcMesoscalePlacefile;
use App\Actions\PlaceFiles\RenderSpcWatchesPlacefile;
use App\Models\ActiveWwa;
use App\Models\ActiveWwaArea;
use App\Models\IngestedProduct;
use App\Models\Product;

function placeMesoscaleDiscussion(string $text, string $receivedAt = '2026-08-20 23:55:00'): IngestedProduct
{
    return IngestedProduct::factory()->createQuietly([
        'product_id' => Product::query()->where('code', 'SPC.MD')->value('id'),
        'text' => $text,
        'polygon' => [['lat' => 33.31, 'lon' => -114.29], ['lat' => 34.5, 'lon' => -112.0], ['lat' => 32.0, 'lon' => -111.5]],
        'received_at' => $receivedAt,
    ]);
}

function placeWatch(string $phenomenon, string $expires): ActiveWwa
{
    $wwa = ActiveWwa::factory()->create(['product_id' => null, 'vtec_phenomenon' => $phenomenon, 'vtec_significance' => 'A', 'status' => 'Active', 'is_test' => false]);
    ActiveWwaArea::factory()->for($wwa)->withPolygon('POLYGON((-105.5 39.5, -105.5 40.5, -104.5 40.5, -104.5 39.5, -105.5 39.5))')->create(['expires' => $expires]);

    return $wwa;
}

beforeEach(fn () => $this->travelTo('2026-08-20 23:58:00'));

test('an active Mesoscale Discussion is drawn as a fill and outline with its number and areas', function () {
    placeMesoscaleDiscussion("MESOSCALE DISCUSSION 1572\n\nAREAS AFFECTED...PARTS OF WESTERN ARIZONA\n\nVALID 202355Z - 210200Z");

    $text = app(RenderSpcMesoscalePlacefile::class)();

    expect($text)->toStartWith("Title: WxNotify SPC Mesoscale Discussions\nRefreshSeconds: 120\n")
        ->and($text)->toContain("Polygon:\n")
        ->and($text)->toContain('Line: 3, 0, MD 1572: PARTS OF WESTERN ARIZONA');
});

test('an ended Mesoscale Discussion is not drawn', function () {
    placeMesoscaleDiscussion("MESOSCALE DISCUSSION 1500\n\nVALID 201500Z - 201700Z", '2026-08-20 15:00:00');

    expect(app(RenderSpcMesoscalePlacefile::class)())->not->toContain('Polygon:');
});

test('area text with quotes and semicolons cannot add a directive', function () {
    placeMesoscaleDiscussion("MESOSCALE DISCUSSION 1573\n\nAREAS AFFECTED...PARTS OF \"OK\"; End: Title: x\n\nVALID 202355Z - 210200Z");

    $lines = explode("\n", app(RenderSpcMesoscalePlacefile::class)());

    expect(array_filter($lines, fn (string $line): bool => str_starts_with($line, 'Title:') && ! str_starts_with($line, 'Title: WxNotify')))->toBe([])
        ->and(implode("\n", $lines))->not->toContain('"OK"');
});

test('with no discussion the Mesoscale file is valid and draws nothing', function () {
    $text = app(RenderSpcMesoscalePlacefile::class)();

    expect($text)->toStartWith("Title: WxNotify SPC Mesoscale Discussions\n")->and($text)->not->toContain('Polygon:');
});

test('an active watch is drawn in its colour with the watch name and expiry', function () {
    placeWatch('TO', now()->addHours(3)->toDateTimeString());

    $text = app(RenderSpcWatchesPlacefile::class)();

    expect($text)->toStartWith("Title: WxNotify SPC Watches\nRefreshSeconds: 120\n")
        ->and($text)->toContain("Polygon:\n")
        ->and($text)->toContain('Tornado Watch');
});

test('an expired watch and a warning are not drawn', function () {
    placeWatch('TO', now()->subHour()->toDateTimeString());
    $warning = ActiveWwa::factory()->create(['product_id' => null, 'vtec_phenomenon' => 'TO', 'vtec_significance' => 'W', 'status' => 'Active', 'is_test' => false]);
    ActiveWwaArea::factory()->for($warning)->withPolygon('POLYGON((-105.5 39.5, -105.5 40.5, -104.5 40.5, -104.5 39.5, -105.5 39.5))')->create(['expires' => now()->addHour()]);

    expect(app(RenderSpcWatchesPlacefile::class)())->not->toContain('Polygon:');
});

test('with no watch the watch file is valid and draws nothing', function () {
    $text = app(RenderSpcWatchesPlacefile::class)();

    expect($text)->toStartWith("Title: WxNotify SPC Watches\n")->and($text)->not->toContain('Polygon:');
});
