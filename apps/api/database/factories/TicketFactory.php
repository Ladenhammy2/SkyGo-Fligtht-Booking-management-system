<?php

namespace Database\Factories;

use App\Domain\Tickets\TicketStatus;
use App\Models\Booking;
use App\Models\BookingPassenger;
use App\Models\Company;
use App\Models\Ticket;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Ticket> */
class TicketFactory extends Factory
{
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'booking_id' => Booking::factory(),
            'booking_passenger_id' => fn (array $attrs) => BookingPassenger::query()->create([
                'booking_id' => $attrs['booking_id'] ?? Booking::factory()->create()->id,
                'seq' => 1, 'type' => 'ADT',
                'first_name' => fake()->firstName(), 'last_name' => fake()->lastName(),
            ])->id,
            'ticket_number' => 'SKG-T-'.fake()->unique()->numerify('##########'),
            'status' => TicketStatus::Issued,
            'issued_at' => now('UTC'),
        ];
    }
}
