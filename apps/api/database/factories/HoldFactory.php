<?php

namespace Database\Factories;

use App\Domain\Inventory\Enums\HoldStatus;
use App\Models\Flight;
use App\Models\Hold;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Hold> */
class HoldFactory extends Factory
{
    protected $model = Hold::class;

    public function definition(): array
    {
        return [
            'flight_id' => Flight::factory(),
            'user_id' => null,
            'reference' => $this->faker->unique()->bothify('HLD-########'),
            'status' => HoldStatus::Active,
            'expires_at' => now()->addMinutes(15),
            'meta' => null,
            'notes' => null,
        ];
    }

    public function expired(): static
    {
        return $this->state(['expires_at' => now()->subMinute()]);
    }

    public function confirmed(): static
    {
        return $this->state(['status' => HoldStatus::Confirmed]);
    }
}
