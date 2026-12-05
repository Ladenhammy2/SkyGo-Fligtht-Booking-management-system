<?php

namespace Database\Factories;

use App\Domain\Network\Enums\FlightStatus;
use App\Models\AircraftType;
use App\Models\Flight;
use App\Models\Route;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Flight>
 */
class FlightFactory extends Factory
{
    protected $model = Flight::class;

    public function definition(): array
    {
        $dep = now()->addDays($this->faker->numberBetween(1, 30))->setTime(8, 0);

        return [
            'route_id' => Route::factory(),
            'flight_number' => 'SK'.$this->faker->numberBetween(100, 999),
            'flight_date' => $dep->toDateString(),
            'dep_at_utc' => $dep,
            'arr_at_utc' => (clone $dep)->addHours(2)->addMinutes(30),
            'aircraft_type_id' => AircraftType::factory(),
            'status' => FlightStatus::Scheduled,
            'is_manual' => false,
        ];
    }

    public function manual(): static
    {
        return $this->state(['is_manual' => true]);
    }

    public function published(): static
    {
        return $this->state(['published_at' => now()]);
    }
}
