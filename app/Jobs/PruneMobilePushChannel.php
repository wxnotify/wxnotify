<?php

namespace App\Jobs;

use App\Actions\Channels\DetachMobilePushDevice;
use App\Models\NotificationChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Drops the push token of a device channel when Firebase said it is no longer valid; the channel stays on its
 * alerts for the phone to take back. It runs a minute after the failed send so the delivery-log row is
 * written first, and it only touches a channel that still holds the token that failed: a phone that registered
 * a fresh token in the meantime keeps it. The queue payload carries a hash of the token, never the token.
 */
class PruneMobilePushChannel implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public function __construct(public int $channelId, public string $tokenHash) {}

    public function handle(): void
    {
        $channel = NotificationChannel::query()
            ->where('id', $this->channelId)
            ->where('channel_type', 'mobile_push')
            ->first();

        if ($channel === null) {
            return;
        }

        if (hash_equals($this->tokenHash, sha1((string) ($channel->config['fcm_token'] ?? '')))) {
            app(DetachMobilePushDevice::class)($channel);
        }
    }
}
