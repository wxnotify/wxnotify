<?php

namespace App\Actions\Schedules;

use App\Actions\Alerts\CanShowHeldAlertInApp;
use App\Jobs\SendQuietAlertBadge;
use App\Models\AlertRule;
use App\Models\DeliveryLog;
use App\Models\NotificationChannel;
use Throwable;

/**
 * Records an alert its rule's schedule held for one channel: the suppressed delivery row, its place in the app's
 * feed for a phone that could have been pushed, and the iPhone's icon badge. It is never sent later.
 */
class RecordHeldAlert
{
    public function __construct(private readonly CanShowHeldAlertInApp $canShowInApp) {}

    /**
     * @param  array<string, mixed>  $attributes  `subject`, and `ingested_product_id` or `batch_key`
     */
    public function __invoke(AlertRule $rule, NotificationChannel $channel, array $attributes): DeliveryLog
    {
        $inApp = ($this->canShowInApp)($channel);

        $log = DeliveryLog::create([
            'alert_rule_id' => $rule->id,
            'notification_channel_id' => $channel->id,
            'user_id' => $rule->user_id,
            'channel_type' => $channel->channel_type,
            'status' => 'suppressed',
            'category' => $rule->category->value,
            'dispatched_at' => now(),
            ...$attributes,
            // Named only when true: on a database not yet migrated, no other held row may fail.
            ...($inApp ? ['in_app' => true] : []),
        ]);

        // After the row, so the badge counts it. Android gets no push for a held alert.
        if ($inApp && ($channel->config['platform'] ?? null) === 'ios') {
            try {
                SendQuietAlertBadge::dispatch($channel->id);
            } catch (Throwable $e) {
                logger()->warning('Failed to queue the quiet alert badge: '.$e::class, ['channel_id' => $channel->id]);
            }
        }

        return $log;
    }
}
