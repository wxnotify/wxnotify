<?php

namespace App\Actions\Schedules;

use App\Models\IngestedProduct;
use App\Models\IngestedProductSegment;
use Illuminate\Support\Collection;

/**
 * Whether what matched is a Tornado Warning that is new or still in effect (a cancellation, expiry or upgrade is not).
 * Without matched segments (a nationwide or office match) every segment of the bulletin counts, and a bulletin with
 * none is read from its own VTEC codes.
 */
class IsTornadoWarning
{
    private const ENDED = ['CAN', 'EXP', 'UPG'];

    /**
     * @param  Collection<int, IngestedProductSegment>  $segments  the matched segments
     */
    public function __invoke(IngestedProduct $product, Collection $segments): bool
    {
        $events = $segments->isNotEmpty() ? $segments : $product->segments()->get();

        if ($events->isEmpty()) {
            $events = collect([$product]);
        }

        return $events->contains(fn (IngestedProduct|IngestedProductSegment $event): bool => $event->vtec_phenomenon === 'TO'
            && $event->vtec_significance === 'W'
            && ! in_array($event->vtec_action, self::ENDED, true));
    }
}
