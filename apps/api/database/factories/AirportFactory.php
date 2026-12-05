<?php

namespace Database\Factories;

use App\Models\Airport;
use App\Models\City;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Airport> */
class AirportFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'city_id' => City::factory(),
            'municipality' => fake()->city(),
            'iata_code' => strtoupper(fake()->unique()->lexify('???')),
            'icao_code' => strtoupper(fake()->unique()->lexify('????')),
            'name' => fake()->city().' International Airport',
            'timezone' => 'Africa/Juba',
            'latitude' => fake()->latitude(),
            'longitude' => fake()->longitude(),
            'elevation_ft' => fake()->numberBetween(0, 8000),
            'terminals' => fake()->numberBetween(1, 4),
            'gates' => null,
            'status' => 'active',
        ];
    }
}
