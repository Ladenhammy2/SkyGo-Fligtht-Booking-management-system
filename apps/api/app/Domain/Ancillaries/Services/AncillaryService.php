<?php

declare(strict_types=1);

namespace App\Domain\Ancillaries\Services;

use App\Domain\Ancillaries\Enums\AncillaryPer;
use App\Domain\Ancillaries\Enums\BookingAncillaryStatus;
use App\Domain\Booking\Enums\PaxType;
use App\Domain\Servicing\Services\RefundService;
use App\Domain\Tickets\TicketNumberAllocator;
use App\Models\Ancillary;
use App\Models\AncillaryPrice;
use App\Models\Booking;
use App\Models\BookingAncillary;
use App\Models\BookingSegment;
use App\Models\Payment;
use App\Models\RefundRequest;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Ancillary catalogue + lifecycle. Products price per route/class/
 * segment scope, sell inside per-flight windows, cap at per-pax/segment/
 * booking limits, and settle into EMD documents with their own
 * void/refund rules — infants never hold paid products.
 */
class AncillaryService
{
    public function __construct(
        private TicketNumberAllocator $numbers,
    ) {}

    /**
     * Sellable products for a booking with per-segment/pax offers resolved.
     * Offers flag `available=false` when the sales window is closed so the
     * UI can render, not hide, the reason.
     *
     * @return list<array<string, mixed>>
     */
    public function catalogue(Booking $booking): array
    {
        $booking->loadMissing(['segments.flight.route', 'segments.bookingClass', 'passengers', 'ancillaries']);
        $segments = $booking->segments;
        $pax = $booking->passengers->reject(fn ($p): bool => $p->type === PaxType::INF)->values();

        $products = Ancillary::query()->withoutGlobalScopes()
            ->where('company_id', $booking->company_id)
            ->where('status', 'active')
            ->where('category', '!=', 'seat_fee')
            ->with(['prices' => fn ($q) => $q->withoutGlobalScopes()->where('status', 'active')])
            ->orderBy('category')->orderBy('name')->get();

        $items = [];
        foreach ($products as $a) {
            $first = $segments->first();
            $basePrice = $a->priced ? $this->priceFor($a, $first?->flight?->route_id, $first?->booking_class_id) : 0;
            if ($a->priced && $basePrice === null && $a->per !== AncillaryPer::Segment && $a->per !== AncillaryPer::PaxSegment) {
                continue; // unpriced product — nothing to sell
            }

            $options = [];
            if ($a->per === AncillaryPer::Segment || $a->per === AncillaryPer::PaxSegment) {
                foreach ($segments as $seg) {
                    $unit = $a->priced ? $this->priceFor($a, $seg->flight?->route_id, $seg->booking_class_id) : 0;
                    if ($a->priced && $unit === null) {
                        continue;
                    }
                    if ($a->per === AncillaryPer::PaxSegment) {
                        foreach ($pax as $p) {
                            $options[] = [
                                'booking_segment_id' => $seg->id,
                                'booking_passenger_id' => $p->id,
                                'unit_minor' => $unit,
                                'available' => $this->windowOpen($a, $seg),
                            ];
                        }
                    } else {
                        $options[] = [
                            'booking_segment_id' => $seg->id,
                            'unit_minor' => $unit,
                            'available' => $this->windowOpen($a, $seg),
                        ];
                    }
                }
            } elseif ($a->per === AncillaryPer::Passenger) {
                foreach ($pax as $p) {
                    $options[] = [
                        'booking_passenger_id' => $p->id,
                        'unit_minor' => $basePrice,
                        'available' => $segments->every(fn ($s): bool => $this->windowOpen($a, $s)),
                    ];
                }
            } else { // booking
                $options[] = [
                    'unit_minor' => $basePrice,
                    'available' => $segments->every(fn ($s): bool => $this->windowOpen($a, $s)),
                ];
            }
            if ($options === []) {
                continue;
            }

            $items[] = [
                'id' => $a->id,
                'code' => $a->code,
                'name' => $a->name,
                'description' => $a->description,
                'category' => $a->category->value,
                'per' => $a->per->value,
                'priced' => $a->priced,
                'refundable' => $a->refundable,
                'limits' => [
                    'booking' => $a->max_per_booking,
                    'pax' => $a->max_per_pax,
                    'segment' => $a->max_per_segment,
                ],
                'options' => $options,
            ];
        }

        return $items;
    }

    /**
     * Resolve a unit price for (route, class): route+class → class →
     * route → base. A class-priced row at 0 means "included in the fare".
     */
    public function priceFor(Ancillary $a, ?int $routeId, ?int $classId): ?int
    {
        return $a->prices
            ->whereNull('seat_type')
            ->filter(fn (AncillaryPrice $p): bool => ($p->route_id === null || $p->route_id === $routeId)
                && ($p->booking_class_id === null || $p->booking_class_id === $classId))
            ->sort(fn (AncillaryPrice $x, AncillaryPrice $y): int => $this->specificity($y) <=> $this->specificity($x))
            ->first()?->amount_minor;
    }

    /** route+class (5) > class (3) > route (2) > base (0) — class wins ties. */
    private function specificity(AncillaryPrice $p): int
    {
        return ($p->route_id !== null ? 2 : 0) + ($p->booking_class_id !== null ? 3 : 0);
    }

    /** Sales window vs this segment's departure. */
    public function windowOpen(Ancillary $a, BookingSegment $seg): bool
    {
        $dep = $seg->flight?->dep_at_utc;
        if ($dep === null || $dep->isPast()) {
            return false;
        }
        $hoursUntil = now('UTC')->diffInHours($dep, false);
        if ($a->window_close_hours !== null && $hoursUntil < $a->window_close_hours) {
            return false;
        }

        return $a->window_open_hours === null || $hoursUntil <= $a->window_open_hours;
    }

    /**
     * Validate + price requested items into attribute rows — the caller
     * persists them. Enforces scope, windows, and per-scope limits.
     *
     * @param  list<array{ancillary_id: int, qty?: int, booking_segment_id?: int|null, booking_passenger_id?: int|null}>  $items
     * @return list<array<string, mixed>> rows ready for ancillaries()->create()
     */
    public function priceItems(Booking $booking, array $items): array
    {
        $booking->loadMissing(['segments.flight', 'segments.bookingClass', 'passengers', 'ancillaries.ancillary']);
        $paxIds = $booking->passengers->reject(fn ($p): bool => $p->type === PaxType::INF)->pluck('id')->all();
        $segIds = $booking->segments->pluck('id')->all();
        $rows = [];

        foreach ($items as $it) {
            $a = Ancillary::query()->withoutGlobalScopes()
                ->where('company_id', $booking->company_id)
                ->where('id', (int) $it['ancillary_id'])
                ->where('status', 'active')->first();
            abort_if($a === null, 422, 'Unknown ancillary.');

            $qty = max(1, (int) ($it['qty'] ?? 1));
            $segId = isset($it['booking_segment_id']) ? (int) $it['booking_segment_id'] : null;
            $paxId = isset($it['booking_passenger_id']) ? (int) $it['booking_passenger_id'] : null;
            $needsSeg = in_array($a->per, [AncillaryPer::Segment, AncillaryPer::PaxSegment], true);
            $needsPax = in_array($a->per, [AncillaryPer::Passenger, AncillaryPer::PaxSegment], true);

            abort_if($needsSeg && ! in_array($segId, $segIds, true), 422, "{$a->code} needs a flight segment.");
            abort_if($needsPax && ! in_array($paxId, $paxIds, true), 422, "{$a->code} needs a passenger.");
            if (! $needsSeg) {
                $segId = null;
            }
            if (! $needsPax) {
                $paxId = null;
            }

            $seg = $needsSeg ? $booking->segments->firstWhere('id', $segId) : $booking->segments->first();
            abort_if($needsSeg && ($seg === null || ! $this->windowOpen($a, $seg)), 422, "{$a->code} sales window is closed.");
            abort_if(! $needsSeg && $booking->segments->every(fn ($s): bool => ! $this->windowOpen($a, $s)), 422,
                "{$a->code} sales window is closed.");

            $unit = $a->priced ? $this->priceFor($a, $seg?->flight?->route_id, $seg?->booking_class_id) : 0;
            abort_if($a->priced && $unit === null, 422, "No price for {$a->code}.");

            // limits — count active qty under the item's own scope
            $pending = collect($rows)->where('ancillary_id', $a->id);
            $this->guardLimit($a, $booking, $pending, $qty, $paxId, $segId);

            $rows[] = [
                'ancillary_id' => $a->id,
                'booking_segment_id' => $segId,
                'booking_passenger_id' => $paxId,
                'qty' => $qty,
                'status' => BookingAncillaryStatus::Pending->value,
                'unit_minor' => (int) $unit,
                'total_minor' => (int) $unit * $qty,
            ];
        }

        return $rows;
    }

    /** @param  Collection<int, array{ancillary_id: int, booking_segment_id: int|null, booking_passenger_id: int|null, qty: int, status: string, unit_minor: int, total_minor: int}>  $pending new rows this request */
    private function guardLimit(Ancillary $a, Booking $booking, $pending, int $qty, ?int $paxId, ?int $segId): void
    {
        $existing = $booking->ancillaries
            ->where('ancillary_id', $a->id)
            ->whereIn('status', BookingAncillaryStatus::active());

        if ($a->max_per_booking !== null) {
            $have = (int) $existing->sum('qty') + (int) $pending->sum('qty');
            abort_if($have + $qty > $a->max_per_booking, 422,
                "{$a->code}: max {$a->max_per_booking} per booking.");
        }
        if ($paxId !== null && $a->max_per_pax !== null) {
            $have = (int) $existing->where('booking_passenger_id', $paxId)->sum('qty')
                + (int) $pending->where('booking_passenger_id', $paxId)->sum('qty');
            abort_if($have + $qty > $a->max_per_pax, 422,
                "{$a->code}: max {$a->max_per_pax} per passenger.");
        }
        if ($segId !== null && $a->max_per_segment !== null) {
            $have = (int) $existing->where('booking_segment_id', $segId)->sum('qty')
                + (int) $pending->where('booking_segment_id', $segId)->sum('qty');
            abort_if($have + $qty > $a->max_per_segment, 422,
                "{$a->code}: max {$a->max_per_segment} per flight.");
        }
    }

    /**
     * Settle hook: pending lines → issued EMDs. Called once a payment
     * succeeds; free (zero-price) adds call it directly with no payment.
     *
     * @return int issued count
     */
    public function issueForBooking(Booking $booking, ?Payment $payment = null): int
    {
        $pending = $booking->ancillaries()
            ->where('status', BookingAncillaryStatus::Pending->value)->get();
        $issued = 0;
        foreach ($pending as $line) {
            $flipped = DB::table('booking_ancillaries')
                ->where('id', $line->id)
                ->where('status', BookingAncillaryStatus::Pending->value)
                ->update([
                    'status' => BookingAncillaryStatus::Issued->value,
                    'emd_number' => $this->numbers->nextEmd($booking->company_id),
                    'issued_at' => now('UTC'),
                    'payment_id' => $payment?->id,
                    'updated_at' => now('UTC'),
                ]);
            $issued += $flipped;
        }

        return $issued;
    }

    /**
     * Void an issued line inside the product's void window — a
     * same-day administrative kill that refunds the EMD in full.
     */
    public function voidLine(BookingAncillary $line, ?User $actor = null, string $method = 'provider'): ?RefundRequest
    {
        $line->loadMissing('ancillary', 'booking');
        abort_unless($line->status === BookingAncillaryStatus::Issued, 422, 'Only issued EMDs can be voided.');
        abort_unless($line->ancillary !== null, 422, 'Product missing.');
        $hours = (int) ($line->ancillary->void_hours ?? 24);
        abort_unless($line->issued_at !== null && $line->issued_at->diffInHours(now('UTC')) < $hours, 422,
            "Void window ({$hours}h) closed — refund instead.");
        $booking = $line->booking;
        abort_if($booking === null, 422, 'Booking missing.');

        $this->flip($line, BookingAncillaryStatus::Voided);
        $this->syncTotal($booking->refresh());

        if ($line->total_minor <= 0) {
            return null;
        }

        return app(RefundService::class)->request(
            $booking, $actor, $line->total_minor,
            "EMD void {$line->emd_number}", 'partial', $method,
        );
    }

    /** Refund an issued line past the void window — refundable products only. */
    public function refundLine(BookingAncillary $line, ?User $actor = null, string $method = 'provider'): ?RefundRequest
    {
        $line->loadMissing('ancillary', 'booking');
        abort_unless($line->status === BookingAncillaryStatus::Issued, 422, 'Only issued EMDs can be refunded.');
        abort_unless($line->ancillary !== null && $line->ancillary->refundable, 422, 'This product is non-refundable.');
        $booking = $line->booking;
        abort_if($booking === null, 422, 'Booking missing.');

        $this->flip($line, BookingAncillaryStatus::Refunded);
        $this->syncTotal($booking->refresh());

        if ($line->total_minor <= 0) {
            return null;
        }

        return app(RefundService::class)->request(
            $booking, $actor, $line->total_minor,
            "EMD refund {$line->emd_number}", 'partial', $method,
        );
    }

    /**
     * Booking cancelled: pending lines die free; issued lines follow the
     * product's refundability (the booking-level refund moves the money).
     */
    public function settleForCancel(Booking $booking): void
    {
        foreach ($booking->ancillaries()->whereIn('status', BookingAncillaryStatus::active())->with('ancillary')->get() as $line) {
            $to = match (true) {
                $line->status === BookingAncillaryStatus::Pending => BookingAncillaryStatus::Voided,
                $line->ancillary?->refundable => BookingAncillaryStatus::Refunded,
                default => BookingAncillaryStatus::Voided,
            };
            $this->flip($line, $to);
        }
        $this->syncTotal($booking->refresh());
    }

    private function flip(BookingAncillary $line, BookingAncillaryStatus $to): void
    {
        DB::table('booking_ancillaries')->where('id', $line->id)
            ->update(['status' => $to->value, 'updated_at' => now('UTC')]);
        $line->status = $to;
    }

    /** Booking total = fares + still-active ancillary rows. */
    public function syncTotal(Booking $booking): void
    {
        $base = (int) $booking->segments()->sum('fare_minor');
        $extras = (int) $booking->ancillaries()
            ->whereIn('status', BookingAncillaryStatus::active())->sum('total_minor');
        $booking->update(['total_minor' => $base + $extras]);
    }

    /**
     * Ancillary revenue for a company/branch over an issued_at window —
     * gross sales, refunds, and net per product.
     *
     * @return array{rows: list<array<string, mixed>>, totals: array<string, int>}
     */
    public function revenue(int $companyId, ?int $branchId, ?string $from, ?string $to): array
    {
        $rows = DB::table('booking_ancillaries as ba')
            ->join('bookings as b', 'b.id', '=', 'ba.booking_id')
            ->join('ancillaries as a', 'a.id', '=', 'ba.ancillary_id')
            ->where('b.company_id', $companyId)
            ->whereIn('ba.status', [BookingAncillaryStatus::Issued->value, BookingAncillaryStatus::Refunded->value, BookingAncillaryStatus::Voided->value])
            ->when($branchId !== null, fn ($q) => $q->where('b.branch_id', $branchId))
            ->when($from !== null, fn ($q) => $q->where('ba.issued_at', '>=', $from.' 00:00:00'))
            ->when($to !== null, fn ($q) => $q->where('ba.issued_at', '<=', $to.' 23:59:59'))
            ->groupBy('a.id', 'a.code', 'a.name', 'a.category')
            ->selectRaw("a.id, a.code, a.name, a.category,
                COALESCE(SUM(CASE WHEN ba.status IN ('issued','refunded','voided') THEN ba.qty END),0) AS qty_sold,
                COALESCE(SUM(CASE WHEN ba.status IN ('issued','refunded','voided') THEN ba.total_minor END),0) AS gross_minor,
                COALESCE(SUM(CASE WHEN ba.status = 'refunded' THEN ba.total_minor END),0) AS refunded_minor,
                COALESCE(SUM(CASE WHEN ba.status = 'voided' THEN ba.total_minor END),0) AS voided_minor")
            ->orderBy('a.category')->orderBy('a.code')
            ->get()
            ->values()
            ->map(fn ($r): array => [
                'id' => (int) $r->id,
                'code' => $r->code,
                'name' => $r->name,
                'category' => $r->category,
                'qty_sold' => (int) $r->qty_sold,
                'gross_minor' => (int) $r->gross_minor,
                'refunded_minor' => (int) $r->refunded_minor,
                'voided_minor' => (int) $r->voided_minor,
                'net_minor' => (int) $r->gross_minor - (int) $r->refunded_minor - (int) $r->voided_minor,
            ])->all();

        return [
            'rows' => array_values($rows),
            'totals' => [
                'gross_minor' => array_sum(array_column($rows, 'gross_minor')),
                'refunded_minor' => array_sum(array_column($rows, 'refunded_minor')),
                'voided_minor' => array_sum(array_column($rows, 'voided_minor')),
                'net_minor' => array_sum(array_column($rows, 'net_minor')),
            ],
        ];
    }
}
