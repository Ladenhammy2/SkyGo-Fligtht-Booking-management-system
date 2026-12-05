<?php

namespace Database\Factories;

use App\Models\Currency;
use App\Models\ExchangeRate;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ExchangeRate> */
class ExchangeRateFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'base_code' => 'USD',
            'quote_code' => Currency::factory(),
            'rate' => fake()->randomFloat(8, 0.5, 1500),
            'effective_from' => now()->subDay(),
            'effective_to' => null,
        ];
    }
}
