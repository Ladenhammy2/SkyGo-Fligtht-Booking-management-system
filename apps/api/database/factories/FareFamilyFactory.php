<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\FareFamily;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<FareFamily> */
class FareFamilyFactory extends Factory
{
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'code' => strtoupper(fake()->unique()->lexify('???')),
            'name' => fake()->words(2, true),
            'cabin' => 'economy',
            'rules' => [
                'refundable' => false,
                'change_fee_minor' => 5000,
                'baggage_pieces' => 1,
                'baggage_weight_kg' => 23,
                'seat_selection' => 'paid',
                'mileage_pct' => 100,
                'priority_boarding' => false,
            ],
            'sort_order' => 0,
            'status' => 'active',
        ];
    }
}
