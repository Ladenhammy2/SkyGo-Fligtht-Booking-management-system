<?php

namespace Database\Factories;

use App\Models\Airline;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Airline> */
class AirlineFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'iata_code' => strtoupper(fake()->unique()->lexify('??')),
            'icao_code' => strtoupper(fake()->unique()->lexify('???')),
            'name' => fake()->company().' Airlines',
            'status' => 'active',
        ];
    }
}
