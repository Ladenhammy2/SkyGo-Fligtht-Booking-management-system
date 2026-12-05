<?php

namespace Database\Factories;

use App\Models\Airport;
use App\Models\Route;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Route>
 */
class RouteFactory extends Factory
{
    protected $model = Route::class;

    public function definition(): array
    {
        return [
            'origin_airport_id' => Airport::factory(),
            'destination_airport_id' => Airport::factory(),
            'distance_nm' => $this->faker->numberBetween(100, 4000),
            'status' => 'active',
        ];
    }
}
