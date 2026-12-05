<?php

namespace Database\Factories;

use App\Models\AircraftType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AircraftType>
 */
class AircraftTypeFactory extends Factory
{
    protected $model = AircraftType::class;

    public function definition(): array
    {
        return [
            'iata_code' => strtoupper($this->faker->unique()->lexify('???')),
            'icao_code' => strtoupper($this->faker->unique()->lexify('????')),
            'manufacturer' => $this->faker->randomElement(['Boeing', 'Airbus', 'Embraer', 'ATR']),
            'name' => $this->faker->words(3, true),
            'typical_seats' => $this->faker->numberBetween(50, 220),
            'mtow_kg' => $this->faker->numberBetween(20000, 100000),
            'range_km' => $this->faker->numberBetween(1500, 7500),
            'cruise_speed_kmh' => $this->faker->numberBetween(600, 900),
            'status' => 'active',
        ];
    }
}
