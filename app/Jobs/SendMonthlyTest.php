<?php

namespace App\Jobs;

use App\Enums\MonthlyTestResult;
use App\Models\NotificationChannel;
use App\Support\Delivery\ChannelDispatcher;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sends one channel's monthly test, claimed beforehand by `tests:dispatch-monthly`. One attempt, so a paid channel is
 * never charged twice; a job still waiting after its deadline records the skip instead of sending late. It is not an
 * alert: no DeliveryLog row and no inbox entry.
 */
class SendMonthlyTest implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(
        public int $channelId,
        public string $period,
        public string $deadline,
    ) {
        // Not `deliveries`: tests are queued in bursts and must never be ahead of a weather alert. The workers read
        // `broadcasts` last, so no deploy needs a new queue name.
        $this->onQueue('broadcasts');
    }

    public function handle(ChannelDispatcher $dispatcher): void
    {
        $channel = NotificationChannel::query()->find($this->channelId);

        if ($channel === null || $channel->monthly_test_period !== $this->period || $channel->monthly_test_result !== MonthlyTestResult::Sending) {
            return;
        }

        if (now()->greaterThan(Carbon::parse($this->deadline))) {
            $this->record(MonthlyTestResult::SkippedUnavailable);

            return;
        }

        try {
            $sent = $dispatcher->send(
                $channel,
                "This is a monthly test from WxNotify. There is no weather hazard. If you received this, \"{$channel->label}\" is working.",
                'WxNotify monthly test',
                ['type' => 'test'],
            )->success;
        } catch (Throwable $e) {
            Log::warning('Monthly test send failed', ['notification_channel_id' => $channel->id, 'exception' => $e::class]);
            $sent = false;
        }

        $this->record($sent ? MonthlyTestResult::Sent : MonthlyTestResult::Failed);
    }

    public function failed(): void
    {
        $this->record(MonthlyTestResult::Failed);
    }

    private function record(MonthlyTestResult $result): void
    {
        NotificationChannel::query()
            ->whereKey($this->channelId)
            ->where('monthly_test_period', $this->period)
            ->where('monthly_test_result', MonthlyTestResult::Sending->value)
            ->update(['monthly_test_result' => $result->value, 'monthly_test_result_at' => now()]);
    }
}
