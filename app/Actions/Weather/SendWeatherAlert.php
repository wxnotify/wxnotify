<?php

namespace App\Actions\Weather;

use App\Actions\Schedules\IsHeldBySchedule;
use App\Actions\Schedules\IsTornadoWarning;
use App\Actions\Schedules\RecordHeldAlert;
use App\Jobs\DeliverWeatherAlert;
use App\Models\AlertRule;
use App\Models\DeliveryLog;
use App\Models\IngestedProduct;
use App\Models\Location;
use App\Models\NotificationChannel;

/**
 * Sends a matched alert to one channel now: queues its delivery, or records it as held when the rule's
 * schedule covers this moment. A deactivated rule is queued regardless, so delivery logs it as skipped.
 */
class SendWeatherAlert
{
    /**
     * @param  list<int>  $segmentIds  the matched IngestedProductSegment ids; empty for a bulletin without segments
     */
    public function __invoke(AlertRule $rule, NotificationChannel $channel, IngestedProduct $product, ?Location $location, array $segmentIds = []): void
    {
        // A backfilled SPC Convective Outlook row (see App\Actions\Pipeline\BackfillOutlookRiskAreas) gets
        // re-matched once PTSDY1 enriches it with real risk-level geometry. Guards against that rematch
        // re-delivering (or re-logging a held row for) a rule/channel/product already handled.
        if (DeliveryLog::where('alert_rule_id', $rule->id)
            ->where('notification_channel_id', $channel->id)
            ->where('ingested_product_id', $product->id)
            ->exists()) {
            return;
        }

        $segments = $product->matchedSegments($segmentIds);

        if ($rule->is_active && app(IsHeldBySchedule::class)($rule, $location, app(IsTornadoWarning::class)($product, $segments))) {
            $log = app(RecordHeldAlert::class)($rule, $channel, [
                'subject' => app(RenderAlertSubject::class)($rule, $product->alertNamesFor($segments), $location, $product, $segments),
                'ingested_product_id' => $product->id,
            ]);

            if ($segments->isNotEmpty()) {
                $log->segments()->attach($segments->modelKeys());
            }

            return;
        }

        DeliverWeatherAlert::dispatch($rule->id, $channel->id, $product->id, $location?->id, $segmentIds);
    }
}
