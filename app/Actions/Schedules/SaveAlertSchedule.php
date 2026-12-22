<?php

namespace App\Actions\Schedules;

use App\Enums\ScheduleType;
use App\Models\AlertSchedule;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Support\CauserResolver;

/**
 * The single writer of schedules, for the dashboard and the app API.
 */
class SaveAlertSchedule
{
    private const WEEKDAYS = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];

    /**
     * @param  array<string, mixed>  $data  `name`, `type`, `days` (keyed 1 = Monday to 7), `send_tornado_warnings`
     *
     * @throws ValidationException
     */
    public function __invoke(User $user, array $data, ?AlertSchedule $schedule = null): AlertSchedule
    {
        abort_if($schedule !== null && $schedule->user_id !== $user->id, 404);

        $attributes = $this->validated($data);

        return app(CauserResolver::class)->withCauser($user, fn (): AlertSchedule => DB::transaction(function () use ($user, $attributes, $schedule): AlertSchedule {
            if ($schedule === null) {
                // Locked so two saves at once cannot both pass the limit.
                User::query()->whereKey($user->id)->lockForUpdate()->first();

                if ($user->alertSchedules()->count() >= AlertSchedule::MAX_PER_USER) {
                    throw ValidationException::withMessages(['name' => 'You can have up to '.AlertSchedule::MAX_PER_USER.' schedules.']);
                }

                return $user->alertSchedules()->create($attributes);
            }

            $schedule->update($attributes);

            return $schedule;
        }));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{name: string, type: string, days: array<int, array<string, string>>, send_tornado_warnings: bool}
     */
    private function validated(array $data): array
    {
        $data['type'] = ($data['type'] ?? null) instanceof ScheduleType ? $data['type']->value : ($data['type'] ?? null);

        $rules = [
            'name' => ['required', 'string', 'max:100'],
            'type' => ['required', Rule::enum(ScheduleType::class)],
            'send_tornado_warnings' => ['required', 'boolean'],
            'days' => ['required', 'array'],
        ];
        $names = [];

        foreach (self::WEEKDAYS as $day => $weekday) {
            $rules["days.{$day}.mode"] = ['required', Rule::in(['off', 'all_day', 'hours'])];
            $names["days.{$day}.mode"] = "{$weekday} setting";

            if (($data['days'][$day]['mode'] ?? null) === 'hours') {
                foreach (['start' => 'start time', 'end' => 'end time'] as $field => $label) {
                    // A time picker may send seconds.
                    if (is_string($data['days'][$day][$field] ?? null) && preg_match('/^\d{2}:\d{2}:\d{2}$/', $data['days'][$day][$field])) {
                        $data['days'][$day][$field] = substr($data['days'][$day][$field], 0, 5);
                    }

                    $rules["days.{$day}.{$field}"] = ['required', 'date_format:H:i'];
                    $names["days.{$day}.{$field}"] = "{$weekday} {$label}";
                }

                $rules["days.{$day}.end"][] = "different:days.{$day}.start";
            }
        }

        Validator::make($data, $rules, ['different' => 'The :attribute must differ from the start time.'], $names)->validate();

        // It would silence every alert that uses it.
        if ($data['type'] === ScheduleType::Active->value && collect($data['days'])->every(fn (array $day): bool => $day['mode'] === 'off')) {
            throw ValidationException::withMessages(['type' => 'Choose hours on at least one day, or alerts using this schedule would never notify you.']);
        }

        $days = [];

        foreach (array_keys(self::WEEKDAYS) as $day) {
            $entry = $data['days'][$day];
            $days[$day] = $entry['mode'] === 'hours'
                ? ['mode' => 'hours', 'start' => $entry['start'], 'end' => $entry['end']]
                : ['mode' => $entry['mode']];
        }

        return [
            'name' => $data['name'],
            'type' => $data['type'],
            'days' => $days,
            'send_tornado_warnings' => (bool) $data['send_tornado_warnings'],
        ];
    }
}
