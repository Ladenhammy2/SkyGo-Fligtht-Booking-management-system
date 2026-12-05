<?php

namespace Database\Factories;

use App\Domain\Booking\Enums\BookingStatus;
use App\Domain\Booking\Enums\PaymentStatus;
use App\Models\Booking;
use App\Models\Company;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Booking> */
class BookingFactory extends Factory
{
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'pnr' => strtoupper(fake()->unique()->lexify('??????')),
            'access_token' => Str::random(40),
            'status' => BookingStatus::Draft,
            'payment_status' => PaymentStatus::Pending,
            'contact_email' => fake()->safeEmail(),
            'pax' => ['ADT' => 1, 'CHD' => 0, 'INF' => 0],
            'currency_code' => 'USD',
            'total_minor' => 0,
        ];
    }
}
