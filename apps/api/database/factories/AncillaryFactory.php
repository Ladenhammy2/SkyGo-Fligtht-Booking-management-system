<?php

namespace Database\Factories;

use App\Models\Ancillary;
use App\Models\Company;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Ancillary> */
class AncillaryFactory extends Factory
{
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'code' => strtoupper(fake()->unique()->lexify('??')),
            'name' => fake()->words(2, true),
            'category' => 'baggage',
            'status' => 'active',
        ];
    }
}
