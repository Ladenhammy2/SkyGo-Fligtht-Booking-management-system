<?php

namespace Database\Factories;

use App\Domain\Fleet\Enums\CabinClass;
use App\Models\BookingClass;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<BookingClass> */
class BookingClassFactory extends Factory
{
    protected $model = BookingClass::class;

    public function definition(): array
    {
        return [
            'code' => strtoupper($this->faker->unique()->lexify('?')),
            'name' => $this->faker->word().' fare',
            'cabin' => CabinClass::Economy,
            'sort_order' => $this->faker->numberBetween(1, 20),
            'is_primary' => false,
            'status' => 'active',
        ];
    }

    public function primary(): static
    {
        return $this->state(['is_primary' => true]);
    }
}
