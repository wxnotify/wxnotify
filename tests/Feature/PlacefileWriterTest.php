<?php

use App\Actions\PlaceFiles\PlacefileWriter;

/**
 * @return array<string, mixed>
 */
function squarePolygon(): array
{
    return ['type' => 'Polygon', 'coordinates' => [[[-97.0, 35.0], [-96.0, 35.0], [-96.0, 36.0], [-97.0, 36.0], [-97.0, 35.0]]]];
}

test('a placefile starts with its title, refresh and the font its text uses', function () {
    $lines = explode("\n", (new PlacefileWriter('WxNotify Test', 300))->render());

    expect($lines[0])->toBe('Title: WxNotify Test')
        ->and($lines[1])->toBe('RefreshSeconds: 300')
        ->and($lines)->toContain('Font: 1, 12, 1, "Arial"');
});

test('a polygon is filled with the colour and alpha on every vertex, lat first, ring closed', function () {
    $text = (new PlacefileWriter('T', 60))->polygon(squarePolygon(), '#e6b366', 110, 'Enhanced')->render();

    expect($text)->toContain("Polygon:\n35.00000, -97.00000, 230, 179, 102, 110\n")
        ->and($text)->toContain("36.00000, -97.00000, 230, 179, 102, 110\n35.00000, -97.00000, 230, 179, 102, 110\nEnd:");
});

test('a polygon with a hole writes the hole as a second contour and a multipolygon writes each polygon', function () {
    $hole = [[-96.8, 35.2], [-96.2, 35.2], [-96.2, 35.8], [-96.8, 35.8], [-96.8, 35.2]];
    $withHole = ['type' => 'Polygon', 'coordinates' => [squarePolygon()['coordinates'][0], $hole]];
    $multi = ['type' => 'MultiPolygon', 'coordinates' => [squarePolygon()['coordinates'], squarePolygon()['coordinates']]];

    $holeText = (new PlacefileWriter('T', 60))->polygon($withHole, '#ffffff', 100, '')->render();
    $multiText = (new PlacefileWriter('T', 60))->polygon($multi, '#ffffff', 100, '')->render();

    expect($holeText)->toContain('35.20000, -96.80000, 255, 255, 255, 100')
        ->and(substr_count($holeText, "Polygon:\n"))->toBe(1)
        ->and(substr_count($multiText, "Polygon:\n"))->toBe(2);
});

test('an outline is a closed line in the colour, with the width and hover', function () {
    $text = (new PlacefileWriter('T', 60))->outline(squarePolygon(), '#66c57d', 2, 'Marginal')->render();

    expect($text)->toContain("Color: 102 197 125\nLine: 2, 0, Marginal\n35.00000, -97.00000\n")
        ->and($text)->toContain("35.00000, -97.00000\nEnd:");
});

test('an unsupported geometry draws nothing', function () {
    $text = (new PlacefileWriter('T', 60))
        ->polygon(['type' => 'Point', 'coordinates' => [-97.0, 35.0]], '#ffffff', 100, 'x')
        ->outline(['type' => 'LineString', 'coordinates' => []], '#ffffff', 1, 'x')
        ->render();

    expect($text)->not->toContain('Polygon:')->and($text)->not->toContain('Line:');
});

test('a marker is a text item with the label and hover in quotes', function () {
    $text = (new PlacefileWriter('T', 60))->marker(35.5, -97.5, 'Home', 'Home, 123 Main St')->render();

    expect($text)->toContain('Text: 35.50000, -97.50000, 1, "Home", "Home, 123 Main St"');
});

test('text from outside cannot break the file or add a directive', function () {
    $evil = "Home\nEnd:\nTitle: x; \"quote\" \\ back";

    $text = (new PlacefileWriter('T', 60))
        ->marker(35.0, -97.0, $evil, $evil)
        ->comment($evil)
        ->render();

    $lines = explode("\n", $text);

    expect(array_filter($lines, fn (string $line): bool => $line === 'End:'))->toBe([])
        ->and(array_filter($lines, fn (string $line): bool => str_starts_with($line, 'Title:') && $line !== 'Title: T'))->toBe([])
        ->and(PlacefileWriter::clean($evil))->not->toContain("\n")->not->toContain('"')->not->toContain(';')->not->toContain('\\');
});

test('clean limits text to 120 characters', function () {
    expect(mb_strlen(PlacefileWriter::clean(str_repeat('a', 300))))->toBe(120);
});

test('a comment is one line starting with a semicolon', function () {
    $text = (new PlacefileWriter('T', 60))->comment("Day 4 unavailable\nsecond line")->render();

    expect($text)->toContain("\n; Day 4 unavailable second line\n");
});

test('a geometry collection draws each polygon it holds', function () {
    $collection = ['type' => 'GeometryCollection', 'geometries' => [squarePolygon(), ['type' => 'Point', 'coordinates' => [-97.0, 35.0]], squarePolygon()]];

    $text = (new PlacefileWriter('T', 60))->polygon($collection, '#ffffff', 100, 'x')->render();

    expect(substr_count($text, "Polygon:\n"))->toBe(2);
});
