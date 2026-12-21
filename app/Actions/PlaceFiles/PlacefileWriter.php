<?php

namespace App\Actions\PlaceFiles;

/**
 * Builds the text of one GRLevelX placefile (the format GR2Analyst, GRLevel3 and Supercell-Wx read):
 * a header, then drawing statements in the order they were added. Geometry comes in as GeoJSON
 * (`[lng, lat]`) and goes out as `lat, lon`. A polygon is filled with the colour and alpha written on every
 * vertex (the format's per-vertex RGBA), each ring is its own contour closed by repeating its first point, so a
 * hole is just another ring. Every piece of text that does not come from this class passes through clean(): a
 * label or an area name must never be able to end a block, start a directive or comment out the rest of a line.
 */
class PlacefileWriter
{
    private const MAX_TEXT = 120;

    /** @var list<string> */
    private array $lines;

    public function __construct(string $title, int $refreshSeconds)
    {
        $this->lines = [
            'Title: '.self::clean($title),
            'RefreshSeconds: '.$refreshSeconds,
            'Font: 1, 12, 1, "Arial"',
        ];
    }

    public function comment(string $text): static
    {
        $this->lines[] = '; '.self::clean($text);

        return $this;
    }

    /**
     * @param  array<string, mixed>  $geometry
     */
    public function polygon(array $geometry, string $hexColor, int $alpha, string $hover): static
    {
        [$red, $green, $blue] = self::rgb($hexColor);

        foreach (self::polygons($geometry) as $rings) {
            $this->lines[] = 'Polygon:';

            foreach ($rings as $ring) {
                foreach (self::closed($ring) as [$lng, $lat]) {
                    $this->lines[] = self::coordinate($lat, $lng).", {$red}, {$green}, {$blue}, {$alpha}";
                }
            }

            $this->lines[] = 'End:';
        }

        return $this;
    }

    /**
     * @param  array<string, mixed>  $geometry
     */
    public function outline(array $geometry, string $hexColor, int $width, string $hover): static
    {
        [$red, $green, $blue] = self::rgb($hexColor);

        foreach (self::polygons($geometry) as $rings) {
            foreach ($rings as $ring) {
                $this->lines[] = "Color: {$red} {$green} {$blue}";
                $this->lines[] = "Line: {$width}, 0, ".self::clean($hover);

                foreach (self::closed($ring) as [$lng, $lat]) {
                    $this->lines[] = self::coordinate($lat, $lng);
                }

                $this->lines[] = 'End:';
            }
        }

        return $this;
    }

    public function marker(float $lat, float $lng, string $label, string $hover): static
    {
        $this->lines[] = 'Text: '.self::coordinate($lat, $lng).', 1, "'.self::clean($label).'", "'.self::clean($hover).'"';

        return $this;
    }

    public function render(): string
    {
        return implode("\n", $this->lines)."\n";
    }

    /**
     * One line of plain text: whitespace (newlines included) collapsed, and the characters the format gives a
     * meaning (double quote, backslash, semicolon) removed, then cut to 120 characters.
     */
    public static function clean(string $text): string
    {
        $text = preg_replace('/\s+/u', ' ', $text) ?? '';
        $text = str_replace(['"', '\\', ';'], '', $text);

        return mb_substr(trim($text), 0, self::MAX_TEXT);
    }

    /**
     * @param  array<string, mixed>  $geometry
     * @return list<list<list<array{0: float, 1: float}>>>
     */
    private static function polygons(array $geometry): array
    {
        if (($geometry['type'] ?? null) === 'GeometryCollection') {
            $polygons = [];

            foreach (is_array($geometry['geometries'] ?? null) ? $geometry['geometries'] : [] as $part) {
                if (is_array($part)) {
                    array_push($polygons, ...self::polygons($part));
                }
            }

            return $polygons;
        }

        $coordinates = $geometry['coordinates'] ?? null;

        if (! is_array($coordinates)) {
            return [];
        }

        return match ($geometry['type'] ?? null) {
            'Polygon' => [$coordinates],
            'MultiPolygon' => array_values($coordinates),
            default => [],
        };
    }

    /**
     * @param  list<array{0: float, 1: float}>  $ring
     * @return list<array{0: float, 1: float}>
     */
    private static function closed(array $ring): array
    {
        $ring = array_values($ring);

        if ($ring !== [] && $ring[0] !== $ring[array_key_last($ring)]) {
            $ring[] = $ring[0];
        }

        return $ring;
    }

    private static function coordinate(float $lat, float $lng): string
    {
        return number_format($lat, 5, '.', '').', '.number_format($lng, 5, '.', '');
    }

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    private static function rgb(string $hexColor): array
    {
        $hex = ltrim($hexColor, '#');

        return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    }
}
