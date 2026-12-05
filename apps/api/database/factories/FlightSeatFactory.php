<?php

namespace Database\Factories;

use App\Domain\Fleet\Enums\CabinClass;
use App\Domain\Fleet\Enums\SeatKind;
use App\Domain\Fleet\Enums\SeatType;
use App\Domain\Network\Enums\FlightSeatStatus;
use App\Models\Flight;
use App\Models\FlightSeat;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FlightSeat>
 */
class FlightSeatFactory extends Factory
{
    protected $model = FlightSeat::class;

    public function definition(): array
    {
        return [
            'flight_id' => Flight::factory(),
            'row_number' => $this->faker->numberBetween(1, 40),
            'column_index' => $this->faker->numberBetween(1, 10),
            'seat_letter' => $this->faker->randomElement(['A', 'B', 'C', 'D', 'E', 'F']),
            'kind' => SeatKind::Seat,
            'cabin' => CabinClass::Economy,
            'seat_type' => SeatType::Regular,
            'status' => FlightSeatStatus::Available,
        ];
    }
}
