<?php

namespace Database\Factories;

use App\Models\BookingClass;
use App\Models\Company;
use App\Models\Fare;
use App\Models\FareFamily;
use App\Models\Route;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Fare> */
class FareFactory extends Factory
{
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'route_id' => Route::factory(),
            'fare_family_id' => FareFamily::factory(),
            'booking_class_id' => BookingClass::factory(),
            'pax_type' => 'ADT',
            'trip_type' => 'one_way',
            'currency_code' => 'USD',
            'amount_minor' => fake()->numberBetween(2000, 90000),
            'travel_from' => '2026-01-01',
            'travel_to' => '2027-12-31',
            'status' => 'active',
        ];
    }

    public function chd(): static
    {
        return $this->state(fn (): array => ['pax_type' => 'CHD']);
    }

    public function roundTrip(): static
    {
        return $this->state(fn (): array => ['trip_type' => 'round_trip']);
    }
}
