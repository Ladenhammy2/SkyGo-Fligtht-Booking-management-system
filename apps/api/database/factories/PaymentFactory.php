<?php

namespace Database\Factories;

use App\Domain\Payments\Enums\PaymentRecordStatus;
use App\Models\Booking;
use App\Models\Company;
use App\Models\Payment;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Payment> */
class PaymentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'booking_id' => Booking::factory(),
            'provider' => 'fake',
            'method' => 'card_fake',
            'reference' => 'PAY-'.Str::upper(Str::random(12)),
            'status' => PaymentRecordStatus::Initiated,
            'amount_minor' => fake()->numberBetween(1000, 500000),
            'currency_code' => 'USD',
            'initiated_at' => now('UTC'),
        ];
    }
}
