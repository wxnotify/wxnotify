<?php

namespace App\Actions\Weather;

use App\Enums\OutlookGraphicStatus;
use App\Models\OutlookGraphicHold;
use Illuminate\Database\Eloquent\Builder;
use Throwable;

/**
 * Sends every held alert whose graphic is settled or whose wait is over. A hold is deleted only once its
 * alert has been handed on, so a failure is tried again next minute; DeliverWeatherAlert's own guards stop
 * a second copy.
 */
class ReleaseOutlookGraphicHolds
{
    public function __construct(private SendWeatherAlert $send) {}

    public function __invoke(): void
    {
        OutlookGraphicHold::with(['outlookGraphic.ingestedProduct', 'alertRule.notificationChannels', 'location'])
            ->whereHas('outlookGraphic', fn (Builder $graphic) => $graphic
                ->where('status', '!=', OutlookGraphicStatus::Waiting)
                ->orWhere('alerts_wait_until', '<=', now()))
            ->orderBy('id')
            ->get()
            ->each(function (OutlookGraphicHold $hold): void {
                try {
                    // The rule as it is now: a channel taken off it since gets nothing.
                    $channel = $hold->alertRule->notificationChannels->firstWhere('id', $hold->notification_channel_id);

                    if ($channel !== null) {
                        ($this->send)($hold->alertRule, $channel, $hold->outlookGraphic->ingestedProduct, $hold->location);
                    }

                    $hold->delete();
                } catch (Throwable $e) {
                    logger()->error('Failed to release a held outlook alert', ['outlook_graphic_hold_id' => $hold->id, 'exception' => $e::class]);
                }
            });
    }
}
