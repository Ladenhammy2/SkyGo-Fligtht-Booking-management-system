<?php

namespace Database\Factories;

use App\Domain\Fleet\Enums\CabinClass;
use App\Domain\Fleet\Enums\SeatKind;
use App\Domain\Fleet\Enums\SeatType;
use App\Models\SeatMapSeat;
use App\Models\SeatMapTemplate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SeatMapSeat>
 */
class SeatMapSeatFactory extends Factory
{
    protected $model = SeatMapSeat::class;

    public function definition(): array
    {
        return [
            'seat_map_template_id' => SeatMapTemplate::factory(),
            'row_number' => $this->faker->numberBetween(1, 40),
            'column_index' => $this->faker->numberBetween(1, 10),
            'seat_letter' => $this->faker->randomElement(['A', 'B', 'C', 'D', 'E', 'F']),
            'kind' => SeatKind::Seat,
            'cabin' => CabinClass::Economy,
            'seat_type' => SeatType::Regular,
        ];
    }
}
