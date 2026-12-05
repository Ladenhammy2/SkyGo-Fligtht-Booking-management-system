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
        $iso2 = strtoupper(fake()->unique()->lexify('??'));
        $iso3 = $iso2.strtoupper(fake()->lexify('?'));

        return [
            'iso2' => $iso2,
            'iso3' => $iso3,
            'name' => fake()->unique()->country(),
            'phone_code' => '+'.fake()->numberBetween(1, 999),
            'status' => 'active',
        ];
    }
}
