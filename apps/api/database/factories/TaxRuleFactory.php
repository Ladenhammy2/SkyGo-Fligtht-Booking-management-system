<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\TaxRule;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<TaxRule> */
class TaxRuleFactory extends Factory
{
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'code' => strtoupper(fake()->unique()->bothify('??##')),
            'name' => rtrim(fake()->sentence(3), '.').' tax',
            'scope' => 'per_pax',
            'type' => 'fixed',
            'amount_minor' => fake()->numberBetween(100, 5000),
            'rate_bp' => null,
            'currency_code' => 'USD',
            'sort_order' => 0,
            'status' => 'active',
        ];
    }

    public function percent(int $rateBp): static
    {
        return $this->state(fn (): array => [
            'type' => 'percent', 'rate_bp' => $rateBp, 'amount_minor' => null,
        ]);
    }

    public function perBooking(): static
    {
        return $this->state(fn (): array => ['scope' => 'per_booking']);
    }

    public function perSegment(): static
    {
        return $this->state(fn (): array => ['scope' => 'per_segment']);
    }
}
