<?php

namespace Database\Factories;

use App\Models\Ancillary;
use App\Models\AncillaryPrice;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<AncillaryPrice> */
class AncillaryPriceFactory extends Factory
{
    public function definition(): array
    {
        return [
            'ancillary_id' => Ancillary::factory(),
            'route_id' => null,
            'seat_type' => null,
            'currency_code' => 'USD',
            'amount_minor' => fake()->numberBetween(500, 20000),
            'status' => 'active',
        ];
    }
}
