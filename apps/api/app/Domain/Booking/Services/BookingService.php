<?php

declare(strict_types=1);

namespace App\Domain\Booking\Services;

use App\Domain\Booking\Enums\BookingStatus;
use App\Domain\Booking\Enums\PaymentStatus;
use App\Domain\Inventory\Enums\HoldStatus;
use App\Domain\Inventory\Services\InventoryService;
use App\Domain\Pricing\Services\PricingService;
use App\Models\Ancillary;
use App\Models\AncillaryPrice;
use App\Models\Booking;
use App\Models\BookingSegment;
use App\Models\BookingStatusEvent;
use App\Models\Flight;
use App\Models\FlightInventory;
use App\Models\FlightSeat;
use App\Models\Hold;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Booking engine: quote → draft → travellers → hold → seats/extras →
 * payment intent → confirmation. Drafts are idempotent on `reference`;
 * holds ride §6 claim-then-process inventory; expiry is a sweep.
 */
class BookingService
{
    public function __construct(
        private readonly PricingService $pricing,
        private readonly InventoryService $inventory,
        private readonly PnrAllocator $pnr,
    ) {}

    // ------------------------------------------------------------------
    // draft
    // ------------------------------------------------------------------

    /**
     * Quote → draft. Idempotent on `reference` — a retry returns the same
     * booking. PNR is crypto-random, unambiguous, retried on collision.
     *
     * @param  list<int>  $flightIds
     * @param  list<int>  $familyIds  parallel to $flightIds (per-leg family)
     * @param  array{ADT: int, CHD: int, INF: int}  $pax
     */
    public function createDraft(
        array $flightIds,
        array $familyIds,
        array $pax,
        string $email,
        ?string $phone = null,
        ?string $reference = null,
        ?User $user = null,
        ?int $branchId = null,
    ): Booking {
        abort_unless(count($flightIds) === count($familyIds) && count($flightIds) >= 1,
            422, 'Flights and families must pair up.');

        if ($reference !== null) {
            $existing = Booking::query()->withoutGlobalScopes()
                ->where('reference', $reference)->first();
            if ($existing !== null) {
                return $existing->load(['segments.flight.route.origin', 'segments.flight.route.destination', 'passengers', 'ancillaries']);
            }
        }

        // one persisted quote per leg → each honours its own family
        $segments = [];
        $total = 0;
        $currency = null;
        $quotes = [];
        foreach ($flightIds as $i => $flightId) {
            $q = $this->pricing->quote([(int) $flightId], $pax, null, (int) $familyIds[$i]);
            $quotes[] = $q;
            $currency ??= $q->currency_code;
            abort_unless($q->currency_code === $currency, 422, 'Mixed currencies are not bookable.');
            $segments[] = ['flight_id' => (int) $flightId, 'fare_family_id' => (int) $familyIds[$i], 'fare_minor' => $q->total_minor];
            $total += $q->total_minor;
        }
        $companyId = (int) $quotes[0]->company_id;

        for ($attempt = 0; $attempt < PnrAllocator::MAX_ATTEMPTS * 2; $attempt++) {
            try {
                return DB::transaction(function () use (
                    $companyId, $branchId, $reference, $quotes, $user, $email,
                    $phone, $pax, $currency, $total, $segments,
                ): Booking {
                    $booking = Booking::query()->create([
                        'company_id' => $companyId,
                        'branch_id' => $branchId,
                        'pnr' => $this->pnr->allocate($companyId),
                        'access_token' => Str::random(48),
                        'reference' => $reference,
                        'price_quote_id' => $quotes[0]->id,
                        'user_id' => $user?->id,
                        'status' => BookingStatus::Draft,
                        'payment_status' => PaymentStatus::Unpaid,
                        'contact_email' => $email,
                        'contact_phone' => $phone,
                        'pax' => $pax,
                        'currency_code' => $currency,
                        'total_minor' => $total,
                        'meta' => ['quote_ids' => array_map(fn ($q) => $q->id, $quotes)],
                    ]);
                    foreach ($segments as $leg => $seg) {
                        $booking->segments()->create($seg + ['leg' => $leg]);
                    }
                    $this->recordEvent($booking, null, BookingStatus::Draft, $user);

                    return $booking->load(['segments.flight.route.origin', 'segments.flight.route.destination', 'passengers', 'ancillaries']);
                });
            } catch (QueryException $e) {
                if (PnrAllocator::isPnrCollision($e)) {
                    continue; // redraw
                }
                if ($reference !== null && str_contains($e->getMessage(), '1062')) {
                    return Booking::query()->withoutGlobalScopes()
                        ->where('reference', $reference)->firstOrFail()
                        ->load(['segments.flight.route.origin', 'segments.flight.route.destination', 'passengers', 'ancillaries']);
                }
                throw $e;
            }
        }
        throw ValidationException::withMessages(['pnr' => ['Could not allocate a PNR — retry.']]);
    }

    // ------------------------------------------------------------------
    // travellers + contact (essentials only)
    // ------------------------------------------------------------------

    /**
     * @param  list<array{type: string, title?: string|null, first_name: string, last_name: string, dob?: string|null, document_no?: string|null}>  $passengers
     */
    public function updateTravellers(
        Booking $booking, array $passengers, string $email, ?string $phone,
    ): Booking {
        $this->guardEditable($booking);
        $this->guardPaxManifest($booking, $passengers);

        return DB::transaction(function () use ($booking, $passengers, $email, $phone): Booking {
            $booking->passengers()->delete();
            foreach ($passengers as $seq => $p) {
                $booking->passengers()->create([
                    'seq' => $seq,
                    'type' => $p['type'],
                    'title' => $p['title'] ?? null,
                    'first_name' => $p['first_name'],
                    'last_name' => $p['last_name'],
                    'dob' => $p['dob'] ?? null,
                    'document_no' => $p['document_no'] ?? null,
                ]);
            }
            $booking->update(['contact_email' => $email, 'contact_phone' => $phone]);

            return $booking->load(['segments.flight.route.origin', 'segments.flight.route.destination', 'passengers', 'ancillaries']);
        });
    }

    // ------------------------------------------------------------------
    // hold create (§6 — inventory under countdown)
    // ------------------------------------------------------------------

    /**
     * Reserve one hold per segment on the family's booking class.
     * Idempotent per booking+flight (hold reference `bk-{pnr}-{flight_id}`).
     * INF pax share an adult seat line — seatable = ADT + CHD.
     */
    public function createHolds(Booking $booking, ?int $ttlMinutes = null): Booking
    {
        $this->guardEditable($booking);
        $booking->loadMissing('segments.fareFamily', 'passengers');
        abort_if($booking->passengers->isEmpty(), 422, 'Travellers are required before seats can be held.');

        $seatQty = ((int) ($booking->pax['ADT'] ?? 0)) + ((int) ($booking->pax['CHD'] ?? 0));
        $ttl = $ttlMinutes ?? (int) Setting::get('booking.hold_ttl_minutes', 30, $booking->company_id);
        $expiresAt = now('UTC')->addMinutes($ttl);

        return DB::transaction(function () use ($booking, $seatQty, $ttl, $expiresAt): Booking {
            foreach ($booking->segments as $segment) {
                if ($segment->hold_id !== null) {
                    continue; // already held — idempotent
                }
                $flight = Flight::query()->withoutGlobalScopes()->findOrFail($segment->flight_id);
                $family = $segment->fareFamily;
                abort_unless($family !== null && $family->booking_class_id !== null,
                    422, 'Fare family has no inventory class.');

                $inv = FlightInventory::query()->withoutGlobalScopes()
                    ->where('flight_id', $flight->id)
                    ->where('booking_class_id', $family->booking_class_id)
                    ->firstOrFail();

                $hold = $this->inventory->createHold(
                    $flight,
                    [['flight_inventory_id' => $inv->id, 'qty' => $seatQty]],
                    [],
                    $booking->user,
                    "bk-{$booking->pnr}-{$flight->id}",
                    $ttl,
                );
                $segment->update(['hold_id' => $hold->id]);
            }

            $this->transition($booking, BookingStatus::Held, $booking->user);
            $booking->update(['hold_expires_at' => $expiresAt]);

            return $booking->refresh()->load(['segments.flight.route.origin', 'segments.flight.route.destination', 'passengers', 'ancillaries', 'segments.hold']);
        });
    }

    // ------------------------------------------------------------------
    // seat selection (free per fare rules, else priced ancillary)
    // ------------------------------------------------------------------

    /**
     * @param  list<int>  $flightSeatIds  seats for the seatable pax on this leg
     */
    public function selectSeats(Booking $booking, int $leg, array $flightSeatIds): Booking
    {
        $booking->loadMissing('segments.fareFamily', 'segments.hold.seats');
        $segment = $booking->segments->firstWhere('leg', $leg);
        abort_if($segment === null, 422, 'Unknown leg.');
        $hold = $segment->hold;
        abort_unless($hold !== null && $hold->status === HoldStatus::Active, 422, 'Hold is not active.');

        $seatQty = ((int) ($booking->pax['ADT'] ?? 0)) + ((int) ($booking->pax['CHD'] ?? 0));
        abort_unless(count($flightSeatIds) === $seatQty, 422, "Pick exactly {$seatQty} seat(s).");

        $family = $segment->fareFamily;
        $rule = $family?->rules['seat_selection'] ?? 'paid';
        abort_if($rule === 'none', 422, 'Seat selection is not offered on this fare.');

        return DB::transaction(function () use ($booking, $segment, $hold, $flightSeatIds, $rule, $seatQty): Booking {
            // release currently-held seats on this segment (re-pick allowed)
            $current = $hold->seats->pluck('id');
            if ($current->isNotEmpty()) {
                DB::table('flight_seats')->whereIn('id', $current)
                    ->where('status', 'held')->update(['status' => 'available', 'updated_at' => now('UTC')]);
                $hold->seats()->detach();
                $this->clearSeatFees($booking, $segment);
            }

            $seats = FlightSeat::query()->whereIn('id', $flightSeatIds)
                ->where('flight_id', $segment->flight_id)->lockForUpdate()->get();
            abort_unless($seats->count() === $seatQty, 422, 'Unknown seat(s).');

            $added = 0;
            foreach ($seats as $seat) {
                if (! $this->reserveSeat($seat)) {
                    throw ValidationException::withMessages([
                        'seats' => ['Seat '.$seat->seatNumber().' was just taken — pick another.'],
                    ]);
                }
                if ($rule === 'paid' && $seat->seat_type !== null) {
                    $price = $this->seatPrice($booking->company_id, $segment->flight, (string) $seat->seat_type->value);
                    if ($price !== null) {
                        $booking->ancillaries()->create([
                            'ancillary_id' => $price->ancillary_id,
                            'booking_segment_id' => $segment->id,
                            'qty' => 1,
                            'unit_minor' => $price->amount_minor,
                            'total_minor' => $price->amount_minor,
                            'meta' => ['seat' => $seat->seatNumber(), 'flight_seat_id' => $seat->id],
                        ]);
                        $added += $price->amount_minor;
                    }
                }
            }
            $hold->seats()->attach($seats->pluck('id'));

            if ($added !== 0) {
                $this->retotal($booking);
            }

            return $booking->refresh()->load(['segments.flight.route.origin', 'segments.flight.route.destination', 'passengers', 'ancillaries', 'segments.hold.seats']);
        });
    }

    private function reserveSeat(FlightSeat $seat): bool
    {
        return DB::table('flight_seats')->where('id', $seat->id)
            ->where('status', 'available')
            ->update(['status' => 'held', 'updated_at' => now('UTC')]) === 1;
    }

    private function clearSeatFees(Booking $booking, BookingSegment $segment): void
    {
        $removed = (int) $booking->ancillaries()
            ->where('booking_segment_id', $segment->id)
            ->whereNotNull('meta->seat')
            ->sum('total_minor');
        if ($removed > 0) {
            $booking->ancillaries()
                ->where('booking_segment_id', $segment->id)
                ->whereNotNull('meta->seat')
                ->delete();
            $this->retotal($booking);
        }
    }

    /** public accessor for the seat-map endpoint (same pricing as selectSeats) */
    public function seatPriceFor(Booking $booking, BookingSegment $segment, string $seatType): ?AncillaryPrice
    {
        return $this->seatPrice($booking->company_id, $segment->flight, $seatType);
    }

    private function seatPrice(int $companyId, ?Flight $flight, string $seatType): ?AncillaryPrice
    {
        if ($flight === null) {
            return null;
        }

        $seatFee = Ancillary::query()->withoutGlobalScopes()
            ->where('company_id', $companyId)->where('category', 'seat_fee')
            ->where('status', 'active')->first();
        if ($seatFee === null) {
            return null;
        }

        return $seatFee->prices()->withoutGlobalScopes()
            ->where('seat_type', $seatType)->where('status', 'active')
            ->where(fn ($q) => $q->where('route_id', $flight->route_id)->orWhereNull('route_id'))
            ->orderByRaw('route_id IS NULL') // route-specific wins
            ->first();
    }

    // ------------------------------------------------------------------
    // extras (bags, meals…) — never pre-selected
    // ------------------------------------------------------------------

    /**
     * @param  list<array{ancillary_id: int, qty?: int, booking_segment_id?: int|null}>  $items
     */
    public function setAncillaries(Booking $booking, array $items): Booking
    {
        $this->guardEditable($booking);

        return DB::transaction(function () use ($booking, $items): Booking {
            // keep seat rows; replace everything else
            $booking->ancillaries()->whereNull('meta->seat')->delete();
            foreach ($items as $it) {
                $anc = Ancillary::query()->withoutGlobalScopes()
                    ->where('company_id', $booking->company_id)
                    ->where('id', (int) $it['ancillary_id'])
                    ->where('status', 'active')->firstOrFail();
                $price = $anc->prices()->withoutGlobalScopes()
                    ->whereNull('seat_type')->where('status', 'active')
                    ->orderByRaw('route_id IS NULL')
                    ->first();
                abort_if($price === null, 422, "No price for {$anc->code}.");
                $qty = max(1, (int) ($it['qty'] ?? 1));
                $booking->ancillaries()->create([
                    'ancillary_id' => $anc->id,
                    'booking_segment_id' => $it['booking_segment_id'] ?? null,
                    'qty' => $qty,
                    'unit_minor' => $price->amount_minor,
                    'total_minor' => $price->amount_minor * $qty,
                ]);
            }
            $this->retotal($booking);

            return $booking->refresh()->load(['segments.flight.route.origin', 'segments.flight.route.destination', 'passengers', 'ancillaries', 'segments.hold']);
        });
    }

    // ------------------------------------------------------------------
    // payment intent + confirm + cancel + expiry
    // ------------------------------------------------------------------

    /** Payment method chosen → payment_pending (Phase 9 settles it). */
    public function choosePayment(Booking $booking, string $method): Booking
    {
        abort_unless($booking->status === BookingStatus::Held, 422, 'Seats must be held first.');
        abort_if($booking->payment_status !== PaymentStatus::Unpaid, 422, 'Payment already started.');
        abort_unless($booking->isHoldActive(), 422, 'Hold expired — restart the booking.');

        return DB::transaction(function () use ($booking, $method): Booking {
            $booking->update(['payment_method' => $method, 'payment_status' => PaymentStatus::Pending]);
            $this->transition($booking, BookingStatus::PaymentPending, $booking->user);

            return $booking->refresh()->load(['segments.flight.route.origin', 'segments.flight.route.destination', 'passengers', 'ancillaries', 'segments.hold']);
        });
    }

    /**
     * Settlement received → confirmed. Consumes each segment's hold via
     * the §6 inventory hook (re-acquires lapsed holds); a hold that
     * can't be fulfilled is queued for admin without blocking the rest.
     */
    public function markPaid(Booking $booking, ?Payment $payment = null): Booking
    {
        // Servicing collection (change diff, post-confirm extras) settling
        // on an already-confirmed booking — holds were consumed at the
        // original checkout; just settle the payment side.
        if ($booking->status === BookingStatus::Confirmed) {
            $booking->update(['payment_status' => PaymentStatus::Paid]);

            return $booking->refresh()->load(['segments.flight.route.origin', 'segments.flight.route.destination', 'passengers', 'ancillaries', 'segments.hold']);
        }

        return DB::transaction(function () use ($booking, $payment): Booking {
            $queued = [];
            foreach ($booking->segments()->whereNotNull('hold_id')->with('hold')->get() as $seg) {
                if ($seg->hold === null) {
                    continue;
                }
                if (! $this->inventory->onPaymentReceived($seg->hold)) {
                    $queued[] = $seg->hold_id;
                }
            }

            $booking->update([
                'payment_status' => PaymentStatus::Paid,
                'hold_expires_at' => null,
            ]);
            $this->transition($booking, BookingStatus::Confirmed, $booking->user,
                $payment !== null ? 'payment '.$payment->reference : null);
            if ($queued !== []) {
                BookingStatusEvent::query()->create([
                    'booking_id' => $booking->id,
                    'from_status' => BookingStatus::PaymentPending->value,
                    'to_status' => BookingStatus::Confirmed->value,
                    'reason' => 'holds queued for manual fulfilment: '.implode(',', $queued),
                ]);
            }

            return $booking->refresh()->load(['segments.flight.route.origin', 'segments.flight.route.destination', 'passengers', 'ancillaries', 'segments.hold']);
        });
    }

    /** Restart an expired/abandoned booking back to draft (holds gone). */
    public function restart(Booking $booking): Booking
    {
        abort_unless(
            in_array($booking->status, [BookingStatus::Expired, BookingStatus::Held], true),
            422, 'Only expired or lapsed bookings can restart.'
        );

        return DB::transaction(function () use ($booking): Booking {
            $booking->segments()->whereNotNull('hold_id')->update(['hold_id' => null]);
            $booking->update(['hold_expires_at' => null, 'payment_status' => PaymentStatus::Unpaid, 'payment_method' => null]);
            $this->transition($booking, BookingStatus::Draft, $booking->user, 'hold restart');

            return $booking->refresh()->load(['segments.flight.route.origin', 'segments.flight.route.destination', 'passengers', 'ancillaries']);
        });
    }

    public function cancel(Booking $booking, ?User $actor = null, ?string $reason = null): Booking
    {
        abort_if(in_array($booking->status, [BookingStatus::Confirmed, BookingStatus::Cancelled], true),
            422, "Cannot cancel a {$booking->status->value} booking.");

        return DB::transaction(function () use ($booking, $actor, $reason): Booking {
            foreach ($booking->segments()->whereNotNull('hold_id')->with('hold')->get() as $seg) {
                if ($seg->hold?->status === HoldStatus::Active) {
                    $this->inventory->releaseHold($seg->hold);
                }
            }
            $this->transition($booking, BookingStatus::Cancelled, $actor, $reason);

            return $booking->refresh();
        });
    }

    /**
     * Sweep: lapsed holds → booking expired, inventory released.
     * Claim-then-process via the conditional status flip.
     *
     * @return int expired count
     */
    public function expireDue(int $batch = 100): int
    {
        $expired = 0;
        Booking::query()->withoutGlobalScopes()
            ->whereIn('status', [BookingStatus::Draft->value, BookingStatus::Held->value, BookingStatus::PaymentPending->value])
            ->whereNotNull('hold_expires_at')
            ->where('hold_expires_at', '<', now('UTC'))
            ->limit($batch)
            ->get()
            ->each(function (Booking $booking) use (&$expired): void {
                DB::transaction(function () use ($booking, &$expired): void {
                    $flipped = DB::table('bookings')
                        ->where('id', $booking->id)
                        ->whereIn('status', ['draft', 'held', 'payment_pending'])
                        ->update(['status' => 'expired', 'updated_at' => now('UTC')]);
                    if ($flipped === 0) {
                        return;
                    }
                    foreach ($booking->segments()->whereNotNull('hold_id')->with('hold')->get() as $seg) {
                        if ($seg->hold?->status === HoldStatus::Active) {
                            $this->inventory->releaseHold($seg->hold);
                        }
                    }
                    $this->recordEvent($booking, $booking->status, BookingStatus::Expired, null, 'hold lapsed');
                    $expired++;
                });
            });

        return $expired;
    }

    // ------------------------------------------------------------------
    // internals
    // ------------------------------------------------------------------

    private function retotal(Booking $booking): void
    {
        $base = (int) $booking->segments()->sum('fare_minor');
        $extras = (int) $booking->ancillaries()->sum('total_minor');
        $booking->update(['total_minor' => $base + $extras]);
    }

    private function guardEditable(Booking $booking): void
    {
        abort_unless(
            in_array($booking->status, [BookingStatus::Draft, BookingStatus::Held], true),
            422, "Booking is {$booking->status->value}."
        );
    }

    /** @param  list<array<string, mixed>>  $passengers */
    private function guardPaxManifest(Booking $booking, array $passengers): void
    {
        $want = ['ADT' => (int) ($booking->pax['ADT'] ?? 0), 'CHD' => (int) ($booking->pax['CHD'] ?? 0), 'INF' => (int) ($booking->pax['INF'] ?? 0)];
        $got = ['ADT' => 0, 'CHD' => 0, 'INF' => 0];
        foreach ($passengers as $p) {
            $got[(string) ($p['type'] ?? '')] = ($got[(string) ($p['type'] ?? '')] ?? 0) + 1;
        }
        abort_unless($got === $want, 422, 'Passenger list must match the booked mix.');
    }

    private function transition(Booking $booking, BookingStatus $to, ?User $actor, ?string $reason = null): void
    {
        $from = $booking->status;
        $booking->update(['status' => $to]);
        $this->recordEvent($booking, $from, $to, $actor, $reason);
    }

    private function recordEvent(Booking $booking, ?BookingStatus $from, BookingStatus $to, ?User $actor, ?string $reason = null): void
    {
        BookingStatusEvent::query()->create([
            'booking_id' => $booking->id,
            'from_status' => $from?->value,
            'to_status' => $to->value,
            'actor_id' => $actor?->id,
            'reason' => $reason,
        ]);
    }
}
