<?php

namespace App\Console\Commands;

use App\Actions\MonthlyTests\CheckSevereWeatherRisk;
use App\Actions\MonthlyTests\MonthlyTestSchedule;
use App\Actions\Weather\FetchSpcOutlooks;
use App\Enums\MonthlyTestResult;
use App\Enums\SevereWeatherRisk;
use App\Jobs\SendMonthlyTest;
use App\Models\NotificationChannel;
use App\Models\User;
use App\Settings\GeneralSettings;
use App\Support\Delivery\ChannelDispatcher;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Sends, or records why it skipped, each opted-in channel's monthly test. Runs every fifteen minutes. A test is on
 * time up to 30 minutes after the account's instant and is never sent later or retried. Each channel is claimed for
 * the month with one conditional update before anything is queued, so overlapping runs send once. Nothing at all is
 * recorded for a change (opt-in, time, threshold, staff weekday) made after this month's instant: it starts next month.
 */
class DispatchMonthlyTests extends Command
{
    private const ON_TIME_MINUTES = 30;

    protected $signature = 'tests:dispatch-monthly';

    protected $description = 'Send the due monthly test messages';

    /** @var array<string, mixed>|null */
    private ?array $outlooks = null;

    public function handle(MonthlyTestSchedule $schedule, CheckSevereWeatherRisk $checkRisk, ChannelDispatcher $dispatcher): int
    {
        $weekdayChangedAt = app(GeneralSettings::class)->monthly_test_weekday_changed_at;

        User::query()
            ->whereNull('deletion_requested_at')
            ->whereHas('notificationChannels', fn (Builder $query) => $query->where('monthly_test_enabled', true))
            ->chunkById(200, function ($users) use ($schedule, $checkRisk, $dispatcher, $weekdayChangedAt): void {
                foreach ($users as $user) {
                    try {
                        $this->dispatchFor($user, $schedule, $checkRisk, $dispatcher, $weekdayChangedAt);
                    } catch (Throwable $e) {
                        report($e);
                    }
                }
            });

        return self::SUCCESS;
    }

    private function dispatchFor(User $user, MonthlyTestSchedule $schedule, CheckSevereWeatherRisk $checkRisk, ChannelDispatcher $dispatcher, ?string $weekdayChangedAt): void
    {
        $now = CarbonImmutable::now();
        $at = $schedule($user, $now);

        if ($at === null || $now->lessThan($at)) {
            return;
        }

        if ($user->monthly_test_settings_changed_at?->greaterThan($at) || ($weekdayChangedAt !== null && Carbon::parse($weekdayChangedAt)->greaterThan($at))) {
            return;
        }

        $period = $at->format('Y-m');

        $channels = $user->notificationChannels()
            ->where('monthly_test_enabled', true)
            ->where('monthly_test_enabled_at', '<=', $at->utc())
            ->where(fn (Builder $query) => $query->whereNull('monthly_test_period')->orWhere('monthly_test_period', '!=', $period))
            ->get();

        if ($channels->isEmpty()) {
            return;
        }

        $deadline = $at->addMinutes(self::ON_TIME_MINUTES);

        $skip = $now->greaterThan($deadline)
            ? MonthlyTestResult::SkippedUnavailable
            : match ($checkRisk($user, $this->outlooks())) {
                SevereWeatherRisk::Severe => MonthlyTestResult::SkippedSevereWeather,
                SevereWeatherRisk::Unknown => MonthlyTestResult::SkippedOutlookUnavailable,
                SevereWeatherRisk::Clear => null,
            };

        foreach ($channels as $channel) {
            if ($skip !== null) {
                $this->claim($channel, $period, $skip);

                continue;
            }

            $channel->setRelation('user', $user);
            $refusal = $dispatcher->refusalFor($channel);

            if ($refusal !== null) {
                $this->claim($channel, $period, MonthlyTestResult::NotSent, $refusal);
            } elseif ($this->claim($channel, $period, MonthlyTestResult::Sending)) {
                SendMonthlyTest::dispatch($channel->id, $period, $deadline->toIso8601String());
            }
        }
    }

    /**
     * Fetched at most once per run, and only when some account needs it.
     *
     * @return array<string, mixed>
     */
    private function outlooks(): array
    {
        return $this->outlooks ??= app(FetchSpcOutlooks::class)();
    }

    private function claim(NotificationChannel $channel, string $period, MonthlyTestResult $result, ?string $detail = null): bool
    {
        return NotificationChannel::query()
            ->whereKey($channel->id)
            ->where('monthly_test_enabled', true)
            ->where(fn (Builder $query) => $query->whereNull('monthly_test_period')->orWhere('monthly_test_period', '!=', $period))
            ->update([
                'monthly_test_period' => $period,
                'monthly_test_result' => $result->value,
                'monthly_test_detail' => $detail,
                'monthly_test_result_at' => now(),
            ]) === 1;
    }
}
