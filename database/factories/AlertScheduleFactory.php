<?php

namespace Database\Factories;

use App\Enums\ScheduleType;
use App\Models\AlertSchedule;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AlertSchedule>
 */
class AlertScheduleFactory extends Factory
{
    /**
     * Quiet from 22:00 to 07:00 every day.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->state(['timezone' => 'America/Chicago']),
            'name' => 'Nights',
            'type' => ScheduleType::Quiet,
            'days' => array_fill_keys(range(1, 7), ['mode' => 'hours', 'start' => '22:00', 'end' => '07:00']),
            'send_tornado_warnings' => true,
        ];
    }

    public function active(): static
    {
        return $this->state(['type' => ScheduleType::Active]);
    }

    public function quiet(): static
    {
        return $this->state(['type' => ScheduleType::Quiet]);
    }

    /**
     * These hours on the given ISO weekdays; every other day is off.
     *
     * @param  list<int>  $days
     */
    public function hours(string $start, string $end, array $days = [1, 2, 3, 4, 5, 6, 7]): static
    {
        return $this->state(['days' => array_replace(
            array_fill_keys(range(1, 7), ['mode' => 'off']),
            array_fill_keys($days, ['mode' => 'hours', 'start' => $start, 'end' => $end]),
        )]);
    }
}
