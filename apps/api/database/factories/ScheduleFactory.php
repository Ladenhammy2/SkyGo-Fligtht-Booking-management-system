<?php

namespace Database\Factories;

use App\Domain\Network\Enums\ScheduleStatus;
use App\Models\AircraftType;
use App\Models\Route;
use App\Models\Schedule;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Schedule>
 */
class ScheduleFactory extends Factory
{
    protected $model = Schedule::class;

    public function definition(): array
    {
        return [
            'route_id' => Route::factory(),
            'flight_number' => 'SK'.$this->faker->unique()->numberBetween(100, 999),
            'aircraft_type_id' => AircraftType::factory(),
            'days_of_week' => [1, 3, 5],
            'valid_from' => now()->subWeek()->toDateString(),
            'valid_to' => now()->addMonths(6)->toDateString(),
            'dep_time_local' => '08:00',
            'arr_time_local' => '10:30',
            'arr_day_offset' => 0,
            'turnaround_minutes' => 45,
            'status' => ScheduleStatus::Active,
        ];
    }

    public function draft(): static
    {
        return $this->state(['status' => ScheduleStatus::Draft]);
    }
}
