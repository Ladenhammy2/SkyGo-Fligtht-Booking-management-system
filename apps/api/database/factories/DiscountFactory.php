<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\Discount;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Discount> */
class DiscountFactory extends Factory
{
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'code' => strtoupper(fake()->unique()->bothify('??##')),
            'name' => rtrim(fake()->sentence(3), '.').' discount',
            'type' => 'percent',
            'rate_bp' => 1000,
            'amount_minor' => null,
            'applies_to' => 'base',
            'status' => 'active',
        ];
    }

    public function fixed(int $minor, string $currency = 'USD'): static
    {
        return $this->state(fn (): array => [
            'type' => 'fixed', 'amount_minor' => $minor,
            'rate_bp' => null, 'currency_code' => $currency,
        ]);
    }

    public function onTotal(): static
    {
        return $this->state(fn (): array => ['applies_to' => 'total']);
    }
}
