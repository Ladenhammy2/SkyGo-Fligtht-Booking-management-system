<?php

namespace Database\Factories;

use App\Models\Country;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Country> */
class CountryFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        $iso3 = strtoupper(fake()->unique()->lexify('???'));

        return [
            'iso2' => substr($iso3, 0, 2),
            'iso3' => $iso3,
            'name' => fake()->unique()->country(),
            'phone_code' => '+'.fake()->numberBetween(1, 999),
            'status' => 'active',
        ];
    }
}
