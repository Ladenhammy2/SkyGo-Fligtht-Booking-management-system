<?php

declare(strict_types=1);

namespace App\Domain\Operations\Services;

use App\Domain\Ancillaries\Services\AncillaryService;
use App\Domain\Booking\Enums\BookingStatus;
use App\Domain\Documents\DocumentService;
use App\Domain\Inventory\Enums\HoldStatus;
use App\Domain\Inventory\Services\InventoryService;
use App\Domain\Network\Enums\FlightStatus;
use App\Domain\Notifications\Services\NotificationService;
use App\Domain\Operations\Enums\DisruptionBookingStatus;
use App\Domain\Operations\Enums\DisruptionKind;
use App\Domain\Operations\Events\DisruptionUpdated;
use App\Domain\Servicing\Services\RefundService;
use App\Domain\Tickets\TicketService;
use App\Models\Booking;
use App\Models\BookingStatusEvent;
use App\Models\Disruption;
use App\Models\DisruptionBooking;
use App\Models\Flight;
use App\Models\FlightInventory;
use App\Models\RefundRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Disruption cases — delay-over-threshold / cancellation opens one case
 * per flight; every affected booking gets a resolution row that ends
 * `rebooked` (free involuntary move) or `refunded` (full involuntary
 * refund, provider or voucher). Notifications are idempotent: only
 * `pending` rows are ever queued, and rebook/refund claim the row in
 * the same transaction that applies the change, so a double-submit
 * or concurrent staff action loses atomically.
 */
class DisruptionService
{
    public function __construct(
        private readonly InventoryService $inventory,
        private readonly NotificationService $notifications,
        private readonly RefundService $refunds,
        private readonly AncillaryService $ancillaries,
        private readonly TicketService $tickets,
        private readonly DocumentService $documents,
    ) {}

    /**
     * Open (or escalate) the disruption for a flight; ensure a row per
     * affected booking; notify all still-pending rows.
     */
    public function open(Flight $flight, DisruptionKind $kind, ?string $reason, ?int $delayMinutes, ?User $actor): Disruption
    {
        $d = Disruption::query()->withoutGlobalScopes()
            ->firstOrCreate(
                ['flight_id' => $flight->id],
                [
                    'company_id' => $flight->company_id,
                    'kind' => $kind->value,
                    'reason' => $reason,
                    'delay_minutes' => $delayMinutes,
                    'status' => 'open',
                    'created_by' => $actor?->id,
                ],
            );

        // escalation: delay → cancel (or a worse delay) rewrites the case
        $changes = [];
        if ($kind === DisruptionKind::Cancel && $d->kind !== DisruptionKind::Cancel) {
            $changes['kind'] = DisruptionKind::Cancel->value;
        }
        if ($delayMinutes !== null) {
            $changes['delay_minutes'] = $delayMinutes;
        }
        if ($reason !== null && $d->reason !== $reason) {
            $changes['reason'] = $reason;
        }
        if ($d->status !== 'open') {
            $changes['status'] = 'open';
        }
        if ($changes !== []) {
            $d->update($changes);
        }

        // one row per confirmed booking on this flight — new bookings
        // confirmed after the case opened get swept in too
        $bookings = $this->affectedBookings($flight);
        foreach ($bookings as $b) {
            DisruptionBooking::query()->firstOrCreate(
                ['disruption_id' => $d->id, 'booking_id' => $b->id],
                ['status' => DisruptionBookingStatus::Pending->value],
            );
        }

        $this->notifyPending($d->refresh());
        DisruptionUpdated::dispatch($d->id, $d->company_id, $d->flight_id, $d->kind->value);

        return $d;
    }

    /**
     * Confirmed bookings with a segment on the disrupted flight.
     *
     * @return Collection<int, Booking>
     */
    public function affectedBookings(Flight $flight): Collection
    {
        return Booking::query()->withoutGlobalScopes()
            ->whereHas('segments', fn ($q) => $q->where('flight_id', $flight->id))
            ->where('status', BookingStatus::Confirmed->value)
            ->get();
    }

    /**
     * Queue the disruption notice for rows that haven't been told yet.
     * Idempotent — only `pending` rows notify, so re-runs are free.
     *
     * @return int newly notified count
     */
    public function notifyPending(Disruption $d): int
    {
        $rows = $d->bookings()->where('status', DisruptionBookingStatus::Pending->value)
            ->with('booking')->get();
        $d->loadMissing('flight.route.origin', 'flight.route.destination');
        $sent = 0;

        foreach ($rows as $row) {
            $booking = $row->booking;
            if ($booking === null) {
                continue;
            }
            $flight = $d->flight;
            $vars = [
                'flight' => (string) $flight?->flight_number,
                'date' => $flight?->flight_date?->toDateString() ?? '',
                'route' => $flight !== null
                    ? "{$flight->route?->origin?->iata_code}→{$flight->route?->destination?->iata_code}"
                    : '',
                'reason' => (string) ($d->reason ?? ''),
                'delay' => $d->delay_minutes !== null
                    ? " — expected to depart {$d->delay_minutes} minutes late"
                    : '',
            ];
            $this->notifications->queueBooking(
                $booking, 'disruption_'.$d->kind->value, $vars,
            );
            $row->update([
                'status' => DisruptionBookingStatus::Notified->value,
                'notified_at' => now('UTC'),
            ]);
            $sent++;
        }

        return $sent;
    }

    /**
     * Alternative flights for a booking row: same route, published,
     * departing within ±window days of the original, and able to take
     * the pax on the segment's inventory class.
     *
     * @return list<array<string, mixed>>
     */
    public function options(DisruptionBooking $row): array
    {
        $row->loadMissing(['disruption.flight', 'booking.segments.fareFamily', 'booking.passengers']);
        $booking = $row->booking;
        $disrupted = $row->disruption?->flight;
        if ($booking === null || $disrupted === null) {
            abort(422, 'Row missing booking.');
        }
        $seg = $booking->segments->firstWhere('flight_id', $disrupted->id);
        if ($seg === null) {
            abort(422, 'No disrupted segment.');
        }
        $family = $seg->fareFamily;
        abort_if($family === null || $family->booking_class_id === null, 422, 'Fare family has no inventory class.');

        $seatQty = (int) ($booking->pax['ADT'] ?? 0) + (int) ($booking->pax['CHD'] ?? 0);
        $days = (int) config('operations.rebook_window_days', 3);
        $origin = $disrupted->dep_at_utc;
        $start = $origin->copy()->subDays($days);
        if ($start->isPast()) {
            $start = now('UTC');
        }

        $options = Flight::query()->withoutGlobalScopes()
            ->where('route_id', $disrupted->route_id)
            ->whereKeyNot($disrupted->id)
            ->whereNotNull('published_at')
            ->whereIn('status', [FlightStatus::Scheduled->value, FlightStatus::Delayed->value])
            ->where('dep_at_utc', '>=', $start)
            ->where('dep_at_utc', '<=', $origin->copy()->addDays($days))
            ->orderBy('dep_at_utc')
            ->with(['route.origin', 'route.destination'])
            ->get()
            ->map(function (Flight $f) use ($family, $seatQty): array {
                $inv = FlightInventory::query()->withoutGlobalScopes()
                    ->where('flight_id', $f->id)
                    ->where('booking_class_id', $family->booking_class_id)
                    ->first();
                $available = $inv === null ? 0 : (int) $inv->available;

                return [
                    'flight_id' => $f->id,
                    'flight_number' => $f->flight_number,
                    'dep_at_utc' => $f->dep_at_utc->toIso8601String(),
                    'arr_at_utc' => $f->arr_at_utc->toIso8601String(),
                    'origin' => $f->route?->origin?->iata_code,
                    'destination' => $f->route?->destination?->iata_code,
                    'available' => $available,
                    'fits' => $available >= $seatQty,
                ];
            })
            ->filter(fn (array $o): bool => $o['fits'])
            ->all();

        return array_values($options);
    }

    /**
     * Involuntary rebook — move the disrupted segment onto a new flight,
     * keeping the fare family and fare. The row claim, inventory swap and
     * resolution land in one transaction; notifications after commit.
     */
    public function rebook(DisruptionBooking $row, int $newFlightId, ?User $actor = null): Booking
    {
        $row->loadMissing(['disruption.flight', 'booking.segments.fareFamily', 'booking.segments.hold', 'booking.user']);
        $booking = $row->booking;
        $disrupted = $row->disruption?->flight;
        if ($booking === null || $disrupted === null) {
            abort(422, 'Row missing booking.');
        }
        abort_if($booking->status !== BookingStatus::Confirmed, 422, 'Booking is not confirmed.');

        $seg = $booking->segments->firstWhere('flight_id', $disrupted->id);
        abort_if($seg === null, 422, 'No segment on the disrupted flight.');
        $family = $seg->fareFamily;
        abort_if($family === null || $family->booking_class_id === null, 422, 'Fare family has no inventory class.');

        $newFlight = Flight::query()->withoutGlobalScopes()->findOrFail($newFlightId);
        abort_unless($newFlight->route_id === $disrupted->route_id, 422, 'Rebook keeps the same route.');
        abort_unless($newFlight->isPublished(), 422, 'Flight is not published.');
        abort_unless($newFlight->id !== $disrupted->id, 422, 'Already on this flight.');
        abort_if($newFlight->dep_at_utc->isPast(), 422, 'Flight already departed.');
        abort_if(in_array($newFlight->status, [FlightStatus::Cancelled], true), 422, 'Flight is cancelled.');

        $seatQty = (int) ($booking->pax['ADT'] ?? 0) + (int) ($booking->pax['CHD'] ?? 0);
        $inv = FlightInventory::query()->withoutGlobalScopes()
            ->where('flight_id', $newFlight->id)
            ->where('booking_class_id', $family->booking_class_id)
            ->first();
        abort_if($inv === null || $inv->available < $seatQty, 422, 'No seats left on that flight.');

        DB::transaction(function () use ($row, $seg, $booking, $newFlight, $inv, $seatQty, $actor): void {
            // single-winner claim: pending/notified → rebooked
            $claimed = DB::table('disruption_bookings')
                ->where('id', $row->id)
                ->whereIn('status', DisruptionBookingStatus::resolvable())
                ->update([
                    'status' => DisruptionBookingStatus::Rebooked->value,
                    'resolved_at' => now('UTC'),
                    'resolution' => json_encode(['flight_id' => $newFlight->id]),
                    'updated_at' => now('UTC'),
                ]);
            abort_if($claimed === 0, 422, 'This option was already resolved.');

            // hold + confirm the new seats BEFORE releasing the old —
            // same crash-safety rule as voluntary changes
            $hold = $this->inventory->createHold(
                $newFlight,
                [['flight_inventory_id' => $inv->id, 'qty' => $seatQty]],
                [],
                $booking->user ?? $actor,
                "dbr-{$row->id}",
                30,
            );
            $this->inventory->confirmHold($hold);
            if ($seg->hold !== null) {
                $this->inventory->releaseConfirmedHold($seg->hold);
            }
            $seg->update(['flight_id' => $newFlight->id, 'hold_id' => $hold->id]);
        });

        $row->refresh();
        $this->notifications->queueBooking($booking, 'disruption_rebooked', [
            'flight' => (string) $newFlight->flight_number,
            'date' => $newFlight->flight_date->toDateString(),
        ]);
        $this->documents->generateAsync($booking);
        $this->resolveIfDone($row->disruption()->firstOrFail()->refresh());

        return $booking->refresh()->load([
            'segments.flight.route.origin', 'segments.flight.route.destination',
            'passengers', 'ancillaries',
        ]);
    }

    /**
     * Involuntary refund — full paid balance back to provider or as a
     * voucher, inventory released, booking cancelled, tickets/EMDs settled.
     *
     * @return array{0: Booking, 1: ?RefundRequest}
     */
    public function refund(DisruptionBooking $row, string $method = 'provider', ?User $actor = null): array
    {
        abort_unless(in_array($method, ['provider', 'voucher'], true), 422, 'Unknown refund method.');
        $row->loadMissing(['disruption.flight', 'booking.segments.hold']);
        $booking = $row->booking;
        $disruption = $row->disruption;
        if ($booking === null || $disruption === null) {
            abort(422, 'Row missing booking.');
        }
        abort_if($booking->status !== BookingStatus::Confirmed, 422, 'Booking is not confirmed.');

        $cap = $this->refunds->refundability($booking);
        $refund = null;

        DB::transaction(function () use ($row, $booking, $disruption, $method, $actor, $cap, &$refund): void {
            $claimed = DB::table('disruption_bookings')
                ->where('id', $row->id)
                ->whereIn('status', DisruptionBookingStatus::resolvable())
                ->update([
                    'status' => DisruptionBookingStatus::Refunded->value,
                    'resolved_at' => now('UTC'),
                    'updated_at' => now('UTC'),
                ]);
            abort_if($claimed === 0, 422, 'This option was already resolved.');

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
                'reason' => "disruption {$disruption->kind->value} {$disruption->flight?->flight_number}",
            ]);

            $this->ancillaries->settleForCancel($booking->refresh());
            $this->tickets->voidForBooking($booking->refresh());

            if ($cap['refundable_minor'] > 0) {
                // explicit amount — involuntary refunds never take the fee
                $refund = $this->refunds->request(
                    $booking->refresh(), $actor, $cap['refundable_minor'],
                    "disruption {$disruption->kind->value}", 'partial', $method,
                );
                DB::table('disruption_bookings')->where('id', $row->id)
                    ->update(['resolution' => json_encode([
                        'refund_id' => $refund?->id,
                        'method' => $method,
                    ])]);
            }
        });

        $row->refresh();
        $flight = $disruption->flight;
        $this->notifications->queueBooking($booking->refresh(), 'disruption_refunded', [
            'flight' => (string) $flight?->flight_number,
            'amount' => $refund !== null
                ? number_format($refund->amount_minor / 100, 2).' '.$booking->currency_code
                : '0.00 '.$booking->currency_code,
        ]);
        $this->resolveIfDone($disruption->refresh());

        return [$booking->refresh(), $refund];
    }

    /**
     * Staff queue — unresolved rows on open disruptions, soonest dep first.
     *
     * @return Collection<int, DisruptionBooking>
     */
    public function nonResponders(int $companyId): Collection
    {
        return DisruptionBooking::query()
            ->whereIn('status', DisruptionBookingStatus::resolvable())
            ->whereHas('disruption', fn ($q) => $q->withoutGlobalScopes()
                ->where('company_id', $companyId)->where('status', 'open'))
            ->with([
                'booking:id,pnr,contact_email,contact_phone,status',
                'disruption.flight:id,flight_number,flight_date,dep_at_utc,status',
            ])
            ->get()
            ->sortBy(fn (DisruptionBooking $r) => $r->disruption?->flight?->dep_at_utc)
            ->values();
    }

    /**
     * Expire notified rows that never responded within the window — lets the
     * parent case auto-close once no resolvable rows remain.
     */
    public function expireStale(int $hours): int
    {
        $cutoff = now('UTC')->subHours($hours);

        $disruptionIds = DisruptionBooking::query()
            ->where('status', DisruptionBookingStatus::Notified->value)
            ->where('notified_at', '<', $cutoff)
            ->pluck('disruption_id')->unique();

        if ($disruptionIds->isEmpty()) {
            return 0;
        }

        $n = DisruptionBooking::query()
            ->where('status', DisruptionBookingStatus::Notified->value)
            ->where('notified_at', '<', $cutoff)
            ->whereIn('disruption_id', $disruptionIds)
            ->update([
                'status' => DisruptionBookingStatus::Expired->value,
                'resolved_at' => now('UTC'),
                'resolution' => 'no_response',
            ]);

        Disruption::query()->withoutGlobalScopes()->whereIn('id', $disruptionIds)->get()
            ->each(fn (Disruption $d) => $this->resolveIfDone($d));

        return $n;
    }

    /** Close the case when every row is resolved. */
    private function resolveIfDone(Disruption $d): void
    {
        $open = $d->bookings()->whereIn('status', DisruptionBookingStatus::resolvable())->count();
        if ($open === 0 && $d->status === 'open') {
            $d->update(['status' => 'resolved']);
        }
        DisruptionUpdated::dispatch($d->id, $d->company_id, $d->flight_id, $d->kind->value);
    }
}
