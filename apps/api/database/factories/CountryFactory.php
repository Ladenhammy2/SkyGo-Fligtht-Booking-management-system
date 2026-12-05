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
        // Letter+digit codes are never valid ISO-3166, so they cannot hit
        // the seeded countries table; the retry loop skips codes left
        // behind by committed parallel-worker fixtures.
        do {
            $iso2 = chr(65 + random_int(0, 25)).random_int(0, 9);
        } while (Country::where('iso2', $iso2)->exists());
        do {
            $iso3 = chr(65 + random_int(0, 25)).random_int(0, 9).chr(65 + random_int(0, 25));
        } while (Country::where('iso3', $iso3)->exists());

        return [
            'iso2' => $iso2,
            'iso3' => $iso3,
            'name' => fake()->unique()->country(),
            'phone_code' => '+'.fake()->numberBetween(1, 999),
            'status' => 'active',
        ];
    }
}
