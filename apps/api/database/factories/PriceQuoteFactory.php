<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\PriceQuote;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<PriceQuote> */
class PriceQuoteFactory extends Factory
{
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'quote_key' => hash('sha256', fake()->uuid()),
            'currency_code' => 'USD',
            'base_minor' => 10000,
            'taxes_minor' => 1500,
            'discount_minor' => 0,
            'total_minor' => 11500,
            'pax' => ['ADT' => 1, 'CHD' => 0, 'INF' => 0],
            'legs' => [],
            'lines' => [],
            'promo_code_id' => null,
            'expires_at' => now('UTC')->addMinutes(15),
        ];
    }
}
