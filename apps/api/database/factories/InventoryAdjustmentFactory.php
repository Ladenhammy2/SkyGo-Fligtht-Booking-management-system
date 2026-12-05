<?php

namespace Database\Factories;

use App\Models\FlightInventory;
use App\Models\InventoryAdjustment;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<InventoryAdjustment> */
class InventoryAdjustmentFactory extends Factory
{
    protected $model = InventoryAdjustment::class;

    public function definition(): array
    {
        return [
            'flight_inventory_id' => FlightInventory::factory(),
            'user_id' => null,
            'delta' => $this->faker->numberBetween(-10, 20),
            'authorized_before' => 100,
            'authorized_after' => 110,
            'overbooking_allowed' => false,
            'reason' => $this->faker->sentence(3),
        ];
    }
}
