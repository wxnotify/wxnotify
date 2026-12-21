<?php

namespace App\Actions\PlaceFiles;

use App\Actions\Map\GetLiveWarnings;
use App\Support\LiveWarningKinds;
use Carbon\CarbonImmutable;

/**
 * The SPC Tornado and Severe Thunderstorm Watches in effect, from the same events the Live map draws (one per
 * watch, its WFO row authoritative), filled in the event's own colour with an outline and the name and end time
 * in the hover text. With none in effect the file is valid and draws nothing.
 */
class RenderSpcWatchesPlacefile
{
    private const REFRESH_SECONDS = 120;

    /** The whole of the United States and its territories; GetLiveWarnings clamps it to a bounded box. */
    private const BOUNDS = ['south' => 15.0, 'west' => -170.0, 'north' => 72.0, 'east' => -50.0];

    public function __construct(private GetLiveWarnings $warnings) {}

    public function __invoke(): string
    {
        $file = new PlacefileWriter('WxNotify SPC Watches', self::REFRESH_SECONDS);

        foreach (($this->warnings)(self::BOUNDS, LiveWarningKinds::WATCHES)['events'] as $event) {
            $hover = $event['event'].($event['expires'] === null ? '' : ' until '.CarbonImmutable::parse($event['expires'])->utc()->format('H:i').'Z');

            $file->polygon($event['geometry'], $event['color'], 70, $hover)
                ->outline($event['geometry'], $event['color'], 3, $hover);
        }

        return $file->render();
    }
}
