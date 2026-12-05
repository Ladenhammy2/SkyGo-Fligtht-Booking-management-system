<?php

namespace Database\Factories;

use App\Domain\Fleet\Enums\SeatMapTemplateStatus;
use App\Models\AircraftType;
use App\Models\SeatMapTemplate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SeatMapTemplate>
 */
class SeatMapTemplateFactory extends Factory
{
    protected $model = SeatMapTemplate::class;

    public function definition(): array
    {
        return [
            'aircraft_type_id' => AircraftType::factory(),
            'name' => 'Layout '.$this->faker->unique()->numberBetween(1, 999),
            'version' => 1,
            'status' => SeatMapTemplateStatus::Draft,
        ];
    }

    public function active(): static
    {
        return $this->state(['status' => SeatMapTemplateStatus::Active]);
    }

    public function archived(): static
    {
        return $this->state(['status' => SeatMapTemplateStatus::Archived]);
    }
}
