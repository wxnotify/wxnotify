<?php

namespace App\Actions\PlaceFiles;

use App\Actions\Map\GetActiveMesoscaleDiscussions;

/**
 * The SPC Mesoscale Discussions in effect, drawn as a light fill and a bold outline with the discussion number
 * and its affected areas in the hover text. With none in effect the file is valid and draws nothing.
 */
class RenderSpcMesoscalePlacefile
{
    private const REFRESH_SECONDS = 120;

    private const COLOR = '#2f80ed';

    public function __construct(private GetActiveMesoscaleDiscussions $discussions) {}

    public function __invoke(): string
    {
        $file = new PlacefileWriter('WxNotify SPC Mesoscale Discussions', self::REFRESH_SECONDS);

        foreach (($this->discussions)() as $discussion) {
            $hover = trim('MD '.($discussion['number'] ?? '').': '.($discussion['areas'] ?? ''), ': ');

            $file->polygon($discussion['geometry'], self::COLOR, 50, $hover)
                ->outline($discussion['geometry'], self::COLOR, 3, $hover);
        }

        return $file->render();
    }
}
