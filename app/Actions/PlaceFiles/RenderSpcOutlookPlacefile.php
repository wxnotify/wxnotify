<?php

namespace App\Actions\PlaceFiles;

use App\Actions\Weather\FetchSpcOutlooks;
use App\Support\SpcOutlookColors;
use InvalidArgumentException;

/**
 * The SPC convective outlook as a placefile: Days 1-3 draw the categorical outlook in SPC's colours, Days 4-8 the
 * probability areas of each day. The data is SPC's own GeoJSON fetched by FetchSpcOutlooks (not the database), so a
 * day it could not get is named in a comment, and when nothing came back the file says so: a radar program must
 * never read a failed fetch as "no outlook today". A day with no areas is a quiet day, drawn as nothing.
 */
class RenderSpcOutlookPlacefile
{
    private const REFRESH_SECONDS = 300;

    private const TITLES = [
        'spc-day1' => 'WxNotify SPC Convective Outlook Day 1',
        'spc-day2' => 'WxNotify SPC Convective Outlook Day 2',
        'spc-day3' => 'WxNotify SPC Convective Outlook Day 3',
        'spc-day48' => 'WxNotify SPC Convective Outlook Days 4-8',
    ];

    private const DAYS = [
        'spc-day1' => [1],
        'spc-day2' => [2],
        'spc-day3' => [3],
        'spc-day48' => [4, 5, 6, 7, 8],
    ];

    private const PROBABILITY_COLORS = ['0.15' => '#ffd34d', '0.30' => '#ff8c1a'];

    private const DEFAULT_PROBABILITY_COLOR = '#ffd34d';

    public function __construct(private FetchSpcOutlooks $outlooks) {}

    public function __invoke(string $name): string
    {
        if (! isset(self::DAYS[$name])) {
            throw new InvalidArgumentException("Unknown outlook place file [{$name}].");
        }

        $outlooks = ($this->outlooks)();
        $file = new PlacefileWriter(self::TITLES[$name], self::REFRESH_SECONDS);
        $drawn = 0;

        foreach (self::DAYS[$name] as $day) {
            $layer = $day <= 3 ? 'cat' : 'prob';
            $features = $outlooks["day_{$day}"]['layers'][$layer] ?? null;

            if ($features === null) {
                $file->comment("Day {$day} unavailable");

                continue;
            }

            $drawn++;

            foreach ($features as $feature) {
                $this->draw($file, $day, $feature['label'], $feature['geometry']);
            }
        }

        if ($drawn === 0) {
            $file->comment('Outlook data is unavailable right now');
        }

        return $file->render();
    }

    /**
     * @param  array<string, mixed>  $geometry
     */
    private function draw(PlacefileWriter $file, int $day, string $label, array $geometry): void
    {
        if ($day <= 3) {
            $color = SpcOutlookColors::for($label);
            $hover = "Day {$day}: ".$this->categoryName($label);
            $alpha = 110;
        } else {
            $color = self::PROBABILITY_COLORS[$label] ?? self::DEFAULT_PROBABILITY_COLOR;
            $hover = "Day {$day}: ".$this->percent($label);
            $alpha = 90;
        }

        $file->polygon($geometry, $color, $alpha, $hover)->outline($geometry, $color, 2, $hover);
    }

    private function categoryName(string $label): string
    {
        foreach (SpcOutlookColors::legend() as $category) {
            if ($category['label'] === $label) {
                return $category['name'];
            }
        }

        return $label;
    }

    private function percent(string $label): string
    {
        return is_numeric($label) ? round((float) $label * 100).'% risk' : $label;
    }
}
