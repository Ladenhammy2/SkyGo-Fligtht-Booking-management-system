<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\Discount;
use App\Models\PromoCode;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<PromoCode> */
class PromoCodeFactory extends Factory
{
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'code' => strtoupper(fake()->unique()->bothify('??####')),
            'discount_id' => Discount::factory(),
            'valid_from' => now('UTC')->subDay()->toDateString(),
            'valid_to' => now('UTC')->addMonth()->toDateString(),
            'max_uses' => null,
            'uses' => 0,
            'status' => 'active',
        ];
    }

    public function expired(): static
    {
        return $this->state(fn (): array => [
            'valid_from' => '2020-01-01', 'valid_to' => '2020-12-31',
        ]);
    }
}
