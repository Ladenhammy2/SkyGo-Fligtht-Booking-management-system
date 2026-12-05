<?php

namespace Database\Factories;

use App\Domain\Fleet\Enums\CabinClass;
use App\Models\Flight;
use App\Models\FlightInventory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FlightInventory>
 */
class FlightInventoryFactory extends Factory
{
    protected $model = FlightInventory::class;

    public function definition(): array
    {
        return [
            'flight_id' => Flight::factory(),
            'cabin' => CabinClass::Economy,
            'capacity' => 150,
            'sold' => 0,
            'held' => 0,
        ];
    }
}
