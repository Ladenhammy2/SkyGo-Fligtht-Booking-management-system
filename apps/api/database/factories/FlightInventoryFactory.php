<?php

namespace Database\Factories;

use App\Models\Flight;
use App\Models\FlightInventory;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<FlightInventory> */
class FlightInventoryFactory extends Factory
{
    protected $model = FlightInventory::class;

    public function definition(): array
    {
        return [
            'flight_id' => Flight::factory(),
            'booking_class_id' => null,
            'cabin' => 'economy',
            'authorized' => $this->faker->numberBetween(10, 180),
            'sold' => 0,
            'held' => 0,
            'overbooking_allowed' => false,
        ];
    }
}
