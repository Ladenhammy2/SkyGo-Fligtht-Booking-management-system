<?php

namespace Database\Factories;

use App\Domain\Identity\Enums\BranchType;
use App\Models\Branch;
use App\Models\Company;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Branch> */
class BranchFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'code' => Str::upper(fake()->unique()->lexify('???')),
            'name' => fake()->city().' Office',
            'type' => fake()->randomElement(BranchType::cases()),
            'status' => 'active',
        ];
    }
}
