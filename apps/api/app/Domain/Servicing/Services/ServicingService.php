<?php

declare(strict_types=1);

namespace App\Domain\Servicing\Services;

use App\Domain\Booking\Enums\BookingStatus;
use App\Domain\Booking\Enums\PaymentStatus;
use App\Domain\Documents\DocumentService;
use App\Domain\Inventory\Enums\HoldStatus;
use App\Domain\Inventory\Services\InventoryService;
use App\Domain\Notifications\Services\NotificationService;
use App\Domain\Payments\Services\PaymentService;
use App\Domain\Pricing\Services\PricingService;
use App\Domain\Tickets\TicketService;
use App\Models\Booking;
use App\Models\BookingNote;
use App\Models\BookingPassenger;
use App\Models\BookingStatusEvent;
use App\Models\FareFamily;
use App\Models\Flight;
use App\Models\FlightInventory;
use App\Models\FlightSeat;
use App\Models\Payment;
use App\Models\RefundRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Post-sale servicing: contacts, assistance, seats, extras, flight
 * changes (reprice diff+fee; hold new inventory BEFORE releasing the old,
 * one transaction) and cancellation into the refund engine.
 */
class ServicingService
{
    public function __construct(
        private InventoryService $inventory,
        private PricingService $pricing,
        private PaymentService $payments,
        private RefundService $refunds,
        private NotificationService $notifications,
        private DocumentService $documents,
        private TicketService $tickets,
    ) {}

    /** Guard: only a confirmed/paid (or payment_pending) booking is serviceable. */
    private function guardServiceable(Booking $booking): void
    {
        abort_unless(
            in_array($booking->status, [BookingStatus::Confirmed, BookingStatus::PaymentPending], true),
            422, "Booking is {$booking->status->value} — nothing to service."
        );
    }

    // ------------------------------------------------------------------
    // low-risk edits
    // ------------------------------------------------------------------

    public function updateContacts(Booking $booking, ?string $email, ?string $phone): Booking
    {
        $this->guardServiceable($booking);
        $booking->update(array_filter([
            'contact_email' => $email !== null ? strtolower($email) : null,
            'contact_phone' => $phone,
        ], fn ($v) => $v !== null));

        return $booking->refresh();
    }

    public function updateAssistance(Booking $booking, int $passengerId, ?string $assistance): BookingPassenger
    {
        $this->guardServiceable($booking);
        $pax = $booking->passengers()->whereKey($passengerId)->firstOrFail();
        $pax->update(['assistance' => $assistance !== '' ? $assistance : null]);

        return $pax;
    }

    /** Staff name correction — audited via booking_notes(kind=system).
     * @param  array{first_name?: ?string, last_name?: ?string, title?: ?string}  $names
     */
    public function renamePassenger(Booking $booking, int $passengerId, array $names, ?User $actor): BookingPassenger
    {
        $this->guardServiceable($booking);
        $pax = $booking->passengers()->whereKey($passengerId)->firstOrFail();
        $before = "{$pax->first_name} {$pax->last_name}";
        $pax->update(array_filter([
            'first_name' => $names['first_name'] ?? null,
            'last_name' => $names['last_name'] ?? null,
            'title' => array_key_exists('title', $names) ? $names['title'] : null,
        ], fn ($v) => $v !== null));
        $this->note($booking, $actor, 'system',
            "Name corrected pax #{$pax->seq}: {$before} → {$pax->first_name} {$pax->last_name}");

        return $pax;
    }

    // ------------------------------------------------------------------
    // seats — post-confirm re-pick on the same flight
    // ------------------------------------------------------------------

    /** @param  list<int>  $flightSeatIds */
    public function changeSeats(Booking $booking, int $leg, array $flightSeatIds): Booking
    {
        $this->guardServiceable($booking);
        $booking->loadMissing('segments.hold.seats');
        $segment = $booking->segments->firstWhere('leg', $leg);
        abort_if($segment === null, 422, 'Unknown leg.');

        $seatQty = ((int) ($booking->pax['ADT'] ?? 0)) + ((int) ($booking->pax['CHD'] ?? 0));
        abort_unless(count($flightSeatIds) === $seatQty, 422, "Pick exactly {$seatQty} seat(s).");

        return DB::transaction(function () use ($booking, $segment, $flightSeatIds): Booking {
            $seats = FlightSeat::query()->whereIn('id', $flightSeatIds)
                ->where('flight_id', $segment->flight_id)->lockForUpdate()->get();
            abort_unless($seats->count() === count($flightSeatIds), 422, 'Unknown seat(s).');

            // claim new seats first — occupied→available releases happen after
            foreach ($seats as $seat) {
                $taken = DB::table('flight_seats')->where('id', $seat->id)
                    ->where('status', 'available')
                    ->update(['status' => 'occupied', 'updated_at' => now('UTC')]) === 1;
                if (! $taken) {
                    throw ValidationException::withMessages([
                        'seats' => ['Seat '.$seat->seatNumber().' was just taken — pick another.'],
                    ]);
                }
            }

            // release the segment's currently-held seats into the same flight
            if ($segment->hold !== null) {
                $current = $segment->hold->seats->pluck('id');
                if ($current->isNotEmpty()) {
                    DB::table('flight_seats')->whereIn('id', $current)
                        ->where('status', 'occupied')
                        ->update(['status' => 'available', 'updated_at' => now('UTC')]);
                    $segment->hold->seats()->detach();
                }
                $segment->hold->seats()->attach($seats->pluck('id'));
            }

            return $booking->refresh()->load([
                'segments.flight.route.origin', 'segments.flight.route.destination',
                'passengers', 'ancillaries', 'segments.hold.seats',
            ]);
        });
    }

    // ------------------------------------------------------------------
    // extras — post-confirm ancillaries collect via a fresh payment
    // ------------------------------------------------------------------

    /**
     * @param  list<array{ancillary_id: int, qty?: int}>  $items
     * @return array{0: Booking, 1: ?Payment} payment to collect, if any
     */
    public function addAncillaries(Booking $booking, array $items): array
    {
        $this->guardServiceable($booking);
        abort_if($booking->payment_status === PaymentStatus::Pending, 422,
            'A payment is already in progress.');

        $added = 0;
        DB::transaction(function () use ($booking, $items, &$added): void {
            foreach ($items as $item) {
                $price = DB::table('ancillary_prices')
                    ->where('ancillary_id', (int) $item['ancillary_id'])
                    ->where('company_id', $booking->company_id)->first();
                abort_unless($price !== null, 422, 'Unknown ancillary.');
                $qty = max(1, (int) ($item['qty'] ?? 1));
                $total = (int) $price->amount_minor * $qty;
                $booking->ancillaries()->create([
                    'ancillary_id' => (int) $item['ancillary_id'],
                    'qty' => $qty,
                    'unit_minor' => (int) $price->amount_minor,
                    'total_minor' => $total,
                    'meta' => ['post_booking' => true],
                ]);
                $added += $total;
            }
            $booking->update(['total_minor' => $booking->total_minor + $added]);
        });

        $payment = null;
        if ($added > 0) {
            [$payment] = $this->payments->initiateServicingPayment(
                $booking->refresh(), 'fake', $added, 'extras');
            $booking->update(['payment_status' => PaymentStatus::Pending]);
        }

        return [$booking->refresh(), $payment];
    }

    // ------------------------------------------------------------------
    // flight change — reprice diff + fee; new inventory before old released
    // ------------------------------------------------------------------

    /**
     * Price a change without mutating anything.
     *
     * @return array{old_fare_minor: int, new_total_minor: int, fare_diff_minor: int,
     *               change_fee_minor: int, total_due_minor: int, currency_code: string}
     */
    public function quoteChange(Booking $booking, int $leg, int $newFlightId, int $newFamilyId): array
    {
        $this->guardServiceable($booking);
        $segment = $booking->segments->firstWhere('leg', $leg);
        abort_if($segment === null, 422, 'Unknown leg.');

        $newFlight = Flight::query()->withoutGlobalScopes()->with('route')->findOrFail($newFlightId);
        $oldRouteId = $segment->flight()->withoutGlobalScopes()->value('route_id');
        abort_unless($newFlight->route_id === $oldRouteId, 422, 'Changes keep the same route.');
        abort_unless($newFlight->id !== $segment->flight_id, 422, 'Already on this flight.');

        $family = $segment->fareFamily;
        abort_unless($family !== null, 422, 'Fare family missing.');
        abort_unless(($family->rules['changeable'] ?? true) === true, 422,
            'This fare cannot be changed.');

        $quote = $this->pricing->preview(
            [$newFlightId], array_map('intval', $booking->pax), $newFamilyId
        );

        $fee = (int) ($family->rules['change_fee_minor'] ?? 0);
        $diff = (int) $quote['total_minor'] - (int) $segment->fare_minor;

        return [
            'old_fare_minor' => (int) $segment->fare_minor,
            'new_total_minor' => (int) $quote['total_minor'],
            'fare_diff_minor' => $diff,
            'change_fee_minor' => $fee,
            'total_due_minor' => $diff + $fee,
            'currency_code' => (string) $quote['currency_code'],
        ];
    }

    /**
     * Apply a quoted change atomically: reserve + confirm the new
     * inventory BEFORE releasing the old — any failure rolls the whole
     * thing back, so the customer is never left half-moved.
     *
     * @return array{booking: Booking, due_minor: int, payment: ?Payment, refund: ?RefundRequest}
     */
    public function applyChange(Booking $booking, int $leg, int $newFlightId, int $newFamilyId, ?User $actor = null): array
    {
        $this->guardServiceable($booking);
        abort_if($booking->payment_status === PaymentStatus::Pending, 422,
            'A payment is already in progress.');
        $quote = $this->quoteChange($booking, $leg, $newFlightId, $newFamilyId);
        $segment = $booking->segments->firstWhere('leg', $leg);
        abort_if($segment === null, 422, 'Unknown leg.');

        $due = $quote['total_due_minor'];
        $seatQty = ((int) ($booking->pax['ADT'] ?? 0)) + ((int) ($booking->pax['CHD'] ?? 0));

        DB::transaction(function () use (
            $booking, $segment, $newFlightId, $newFamilyId, $quote, $seatQty, $due, $leg, $actor
        ): void {
            // claim the change once — a racing second change hits 0 rows
            $claimed = DB::table('booking_segments')
                ->where('id', $segment->id)->where('flight_id', $segment->flight_id)
                ->update(['updated_at' => now('UTC')]);
            abort_if($claimed === 0, 422, 'This segment changed concurrently — reload.');

            $newFlight = Flight::query()->withoutGlobalScopes()->findOrFail($newFlightId);
            $family = FareFamily::query()->withoutGlobalScopes()->findOrFail($newFamilyId);
            abort_unless($family->booking_class_id !== null, 422, 'Fare family has no inventory class.');
            $inv = FlightInventory::query()->withoutGlobalScopes()
                ->where('flight_id', $newFlight->id)
                ->where('booking_class_id', $family->booking_class_id)
                ->firstOrFail();

            // 1) new inventory FIRST — hold + confirm inside this tx
            $newHold = $this->inventory->createHold(
                $newFlight,
                [['flight_inventory_id' => $inv->id, 'qty' => $seatQty]],
                [], $booking->user,
                "chg-{$booking->pnr}-{$leg}-{$newFlight->id}-".Str::random(6),
                15,
            );
            $this->inventory->confirmHold($newHold);

            // 2) only now release the old confirmed inventory
            if ($segment->hold !== null) {
                $this->inventory->releaseConfirmedHold($segment->hold);
            }

            // 3) rewrite the segment
            $oldFare = (int) $segment->fare_minor;
            $segment->update([
                'flight_id' => $newFlight->id,
                'fare_family_id' => $family->id,
                'fare_minor' => (int) $quote['new_total_minor'],
                'hold_id' => $newHold->id,
            ]);
            $booking->update(['total_minor' => $booking->total_minor + $quote['fare_diff_minor'] + $quote['change_fee_minor']]);

            $this->note($booking, $actor, 'system', sprintf(
                'Flight changed leg %d → %s (fare %d→%d, fee %d, due %d)',
                $leg, $newFlight->flight_number, $oldFare,
                (int) $quote['new_total_minor'], (int) $quote['change_fee_minor'], $due,
            ));

        });

        // 4) settle the difference outside the inventory tx
        $payment = null;
        $refund = null;
        if ($due > 0) {
            [$payment] = $this->payments->initiateServicingPayment(
                $booking->refresh(), 'fake', $due, 'change');
            $booking->update(['payment_status' => PaymentStatus::Pending]);
        } elseif ($due < 0) {
            $refund = $this->refunds->request($booking->refresh(), $actor,
                -$due, 'flight change down-fare', 'partial');
        }

        $this->notifications->queueBooking($booking, 'booking_changed', [
            'pnr' => $booking->pnr,
        ]);
        $this->documents->generateAsync($booking);

        return [
            'booking' => $booking->refresh()->load([
                'segments.flight.route.origin', 'segments.flight.route.destination',
                'passengers', 'ancillaries', 'segments.hold.seats',
            ]),
            'due_minor' => $due,
            'payment' => $payment,
            'refund' => $refund,
        ];
    }

    // ------------------------------------------------------------------
    // cancel — inventory out, refund per fare rules + 24h window
    // ------------------------------------------------------------------

    /** @return array{0: Booking, 1: ?RefundRequest} */
    public function cancelBooking(Booking $booking, ?User $actor = null, ?string $reason = null): array
    {
        $this->guardServiceable($booking);
        abort_if($booking->payment_status === PaymentStatus::Pending, 422,
            'A payment is already in progress.');

        $refund = null;
        DB::transaction(function () use ($booking, $actor, $reason, &$refund): void {
            foreach ($booking->segments()->whereNotNull('hold_id')->with('hold')->get() as $seg) {
                if ($seg->hold?->status === HoldStatus::Active) {
                    $this->inventory->releaseHold($seg->hold);
                } elseif ($seg->hold?->status === HoldStatus::Confirmed) {
                    $this->inventory->releaseConfirmedHold($seg->hold);
                }
            }

            $booking->update(['status' => BookingStatus::Cancelled]);
            BookingStatusEvent::query()->create([
                'booking_id' => $booking->id,
                'from_status' => BookingStatus::Confirmed->value,
                'to_status' => BookingStatus::Cancelled->value,
                'actor_id' => $actor?->id,
                'reason' => $reason,
            ]);
            $this->note($booking, $actor, 'system',
                'Booking cancelled'.($reason !== null ? " — {$reason}" : ''));

            if ($booking->payment_status === PaymentStatus::Paid
                || $booking->payment_status === PaymentStatus::PartiallyRefunded) {
                $refund = $this->refunds->request($booking->refresh(), $actor, 0, $reason ?? 'customer cancel', 'full');
            }

            // e-tickets dead the moment the booking does — refund state decides void vs refunded
            $this->tickets->voidForBooking($booking->refresh());
        });

        return [$booking->refresh(), $refund];
    }

    // ------------------------------------------------------------------

    private function note(Booking $booking, ?User $actor, string $kind, string $body): void
    {
        BookingNote::query()->create([
            'company_id' => $booking->company_id,
            'booking_id' => $booking->id,
            'user_id' => $actor?->id,
            'kind' => $kind,
            'body' => Str::limit($body, 490),
        ]);
    }
}
