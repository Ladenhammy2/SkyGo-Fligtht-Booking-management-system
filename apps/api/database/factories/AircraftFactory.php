<?php

namespace Database\Factories;

use App\Domain\Fleet\Enums\AircraftStatus;
use App\Models\Aircraft;
use App\Models\AircraftType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Aircraft>
 */
class AircraftFactory extends Factory
{
    protected $model = Aircraft::class;

    public function definition(): array
    {
        return [
            'registration' => strtoupper('5X-'.$this->faker->unique()->lexify('???')),
            'name' => $this->faker->optional()->city(),
            'operator' => 'SkyGo Airways',
            'aircraft_type_id' => AircraftType::factory(),
            'status' => AircraftStatus::Active,
            'flight_hours_total' => $this->faker->numberBetween(0, 40000),
            'flight_cycles_total' => $this->faker->numberBetween(0, 20000),
            'manufacture_year' => $this->faker->numberBetween(1998, 2024),
        ];
    }

    public function maintenance(): static
    {
        return $this->state(['status' => AircraftStatus::Maintenance]);
    }

    public function stored(): static
    {
        return $this->state(['status' => AircraftStatus::Stored]);
    }
}
