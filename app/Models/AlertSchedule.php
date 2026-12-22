<?php

namespace App\Models;

use App\Enums\AlertCategory;
use App\Enums\ScheduleType;
use App\Models\Concerns\BlockedDuringMaintenance;
use Carbon\CarbonInterface;
use Database\Factories\AlertScheduleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A named set of hours per weekday that alerts share. `days` is keyed by ISO weekday (1 = Monday); each entry is
 * ['mode' => 'off'], ['mode' => 'all_day'] or ['mode' => 'hours', 'start' => 'HH:MM', 'end' => 'HH:MM']. The start is
 * included and the end excluded; an end before the start runs past midnight and belongs to the day it starts on.
 */
#[Fillable(['user_id', 'name', 'type', 'days', 'send_tornado_warnings'])]
class AlertSchedule extends Model
{
    /** @use HasFactory<AlertScheduleFactory> */
    use BlockedDuringMaintenance, HasFactory, LogsActivity;

    public const MAX_PER_USER = 20;

    /** Alert categories that obey a schedule; the timed reports have their own send time. */
    public const ELIGIBLE_CATEGORIES = [
        AlertCategory::WeatherAlerts,
        AlertCategory::SpcWpc,
        AlertCategory::Lightning,
        AlertCategory::Threshold,
    ];

    protected function casts(): array
    {
        return [
            'type' => ScheduleType::class,
            'days' => 'array',
            'send_tornado_warnings' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function alertRules(): HasMany
    {
        return $this->hasMany(AlertRule::class);
    }

    /**
     * Turns each rule's old daily quiet window into a quiet schedule, one per owner and window. Tornado warnings
     * stay held, as they were. A window with a missing side or equal ends never held anything, so it gets none.
     * Writes through the query builder: a migration must not trip maintenance mode or write activity rows.
     */
    public static function fromQuietWindows(): void
    {
        $windows = DB::table('alert_rules')
            // The timed reports ignored quiet hours, and have no schedule to pick.
            ->whereIn('category', array_column(self::ELIGIBLE_CATEGORIES, 'value'))
            ->whereNotNull('quiet_hours_start')
            ->whereNotNull('quiet_hours_end')
            ->get(['id', 'user_id', 'quiet_hours_start', 'quiet_hours_end'])
            ->groupBy(fn (object $rule): string => $rule->user_id.'|'.substr($rule->quiet_hours_start, 0, 5).'|'.substr($rule->quiet_hours_end, 0, 5));

        foreach ($windows as $key => $rules) {
            [$userId, $start, $end] = explode('|', $key);

            if ($start === $end) {
                continue;
            }

            $id = DB::table('alert_schedules')->insertGetId([
                'user_id' => $userId,
                'name' => "Quiet {$start}-{$end}",
                'type' => ScheduleType::Quiet->value,
                'days' => json_encode(array_fill_keys(range(1, 7), ['mode' => 'hours', 'start' => $start, 'end' => $end])),
                'send_tornado_warnings' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('alert_rules')->whereIn('id', $rules->pluck('id')->all())->update(['alert_schedule_id' => $id]);
        }
    }

    /**
     * Whether this wall-clock time falls inside the listed hours: today's entry, or yesterday's running past midnight.
     */
    public function covers(CarbonInterface $local): bool
    {
        $time = $local->format('H:i');
        $today = $this->days[$local->dayOfWeekIso] ?? ['mode' => 'off'];
        $yesterday = $this->days[$local->dayOfWeekIso === 1 ? 7 : $local->dayOfWeekIso - 1] ?? ['mode' => 'off'];

        if ($today['mode'] === 'all_day') {
            return true;
        }

        if ($today['mode'] === 'hours' && $time >= $today['start'] && ($time < $today['end'] || $today['end'] < $today['start'])) {
            return true;
        }

        return $yesterday['mode'] === 'hours' && $yesterday['end'] < $yesterday['start'] && $time < $yesterday['end'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logAll()->logOnlyDirty()->dontLogEmptyChanges();
    }
}
