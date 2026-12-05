<?php

declare(strict_types=1);

namespace App\Domain\Tickets;

use App\Models\Booking;
use App\Models\Ticket;
use App\Models\TicketCoupon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Ticket issuance — exactly one ticket per passenger, one coupon per
 * segment. Fully retry-safe: unique keys decide under retries and
 * crashes mid-issuance converge on the next attempt.
 */
class TicketService
{
    public function __construct(private readonly TicketNumberAllocator $allocator) {}

    /** Issue (or re-converge) tickets + coupons for a paid booking. */
    public function issueForBooking(Booking $booking): void
    {
        $booking->loadMissing(['passengers', 'segments']);
        if ($booking->passengers->isEmpty()) {
            return;
        }

        DB::transaction(function () use ($booking): void {
            foreach ($booking->passengers as $pax) {
                $ticket = $this->ticketFor($booking, $pax->id);

                foreach ($booking->segments as $i => $segment) {
                    try {
                        TicketCoupon::query()->create([
                            'ticket_id' => $ticket->id,
                            'booking_segment_id' => $segment->id,
                            'coupon_no' => $i + 1,
                            'status' => CouponStatus::Open,
                        ]);
                    } catch (QueryException $e) {
                        if (! str_contains($e->getMessage(), '1062')) {
                            throw $e;
                        } // coupon already exists — convergence is fine
                    }
                }
            }
        });
    }

    /** @param  int|string  $passengerId */
    private function ticketFor(Booking $booking, $passengerId): Ticket
    {
        try {
            return Ticket::query()->create([
                'company_id' => $booking->company_id,
                'booking_id' => $booking->id,
                'booking_passenger_id' => $passengerId,
                'ticket_number' => $this->allocator->next($booking->company_id),
                'status' => TicketStatus::Issued,
                'issued_at' => now('UTC'),
            ]);
        } catch (QueryException $e) {
            if (! str_contains($e->getMessage(), '1062')) {
                throw $e;
            }

            return Ticket::query()->withoutGlobalScopes()
                ->where('booking_id', $booking->id)
                ->where('booking_passenger_id', $passengerId)
                ->firstOrFail();
        }
    }
}
