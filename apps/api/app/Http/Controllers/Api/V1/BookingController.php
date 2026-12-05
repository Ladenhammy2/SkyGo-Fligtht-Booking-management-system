<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Booking\Services\BookingService;
use App\Domain\Fleet\Enums\SeatKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\BookingAncillariesRequest;
use App\Http\Requests\BookingCreateRequest;
use App\Http\Requests\BookingSeatsRequest;
use App\Http\Requests\BookingTravellersRequest;
use App\Http\Resources\BookingResource;
use App\Models\Ancillary;
use App\Models\Booking;
use App\Models\FlightSeat;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Public booking engine — guests drive it with pnr + access_token.
 * Rate-limited at the route level; every mutation is idempotent.
 */
class BookingController extends Controller
{
    public function __construct(private readonly BookingService $bookings) {}

    /** quote → draft (idempotent on reference) */
    public function store(BookingCreateRequest $request): BookingResource
    {
        $v = $request->validated();
        $booking = $this->bookings->createDraft(
            array_values(array_map('intval', $v['flights'])),
            array_values(array_map('intval', $v['families'])),
            [
                'ADT' => (int) ($v['pax']['ADT'] ?? 0),
                'CHD' => (int) ($v['pax']['CHD'] ?? 0),
                'INF' => (int) ($v['pax']['INF'] ?? 0),
            ],
            $v['contact_email'],
            $v['contact_phone'] ?? null,
            $v['reference'] ?? null,
            $request->user(),
        );

        return new BookingResource($booking);
    }

    /** reload recovery — pnr + token */
    public function show(string $pnr, Request $request): BookingResource
    {
        return new BookingResource($this->resolve($pnr, $request));
    }

    public function travellers(string $pnr, BookingTravellersRequest $request): BookingResource
    {
        $v = $request->validated();

        return new BookingResource($this->bookings->updateTravellers(
            $this->resolve($pnr, $request),
            $v['passengers'],
            $v['contact_email'],
            $v['contact_phone'] ?? null,
        ));
    }

    /** hold create — starts the countdown */
    public function hold(string $pnr, Request $request): BookingResource
    {
        $ttl = $request->integer('ttl_minutes') ?: null;

        return new BookingResource($this->bookings->createHolds(
            $this->resolve($pnr, $request), $ttl,
        ));
    }

    public function seats(string $pnr, BookingSeatsRequest $request): BookingResource
    {
        $v = $request->validated();

        return new BookingResource($this->bookings->selectSeats(
            $this->resolve($pnr, $request),
            (int) $v['leg'],
            array_values(array_map('intval', $v['flight_seat_ids'])),
        ));
    }

    /** seat grid for a leg — priced per the segment's fare family rules */
    public function seatMap(string $pnr, Request $request): JsonResponse
    {
        $booking = $this->resolve($pnr, $request)->loadMissing('segments.fareFamily', 'segments.hold.seats');
        $segment = $booking->segments->firstWhere('leg', (int) $request->query('leg', 0));
        abort_if($segment === null, 422, 'Unknown leg.');

        $rule = $segment->fareFamily?->rules['seat_selection'] ?? 'paid';
        $seats = FlightSeat::query()->where('flight_id', $segment->flight_id)
            ->orderBy('row_number')->orderBy('column_index')->get()
            ->map(function (FlightSeat $s) use ($booking, $segment, $rule) {
                $price = null;
                if ($rule === 'paid' && $s->kind === SeatKind::Seat && $s->seat_type !== null) {
                    $price = $this->bookings->seatPriceFor($booking, $segment, $s->seat_type->value)?->amount_minor;
                }

                return [
                    'id' => $s->id,
                    'row' => $s->row_number,
                    'column' => $s->column_index,
                    'letter' => $s->seat_letter,
                    'number' => $s->seatNumber(),
                    'kind' => $s->kind,
                    'cabin' => $s->cabin,
                    'seat_type' => $s->seat_type,
                    'status' => $s->status,
                    'is_exit' => (bool) $s->is_exit,
                    'price_minor' => $price,
                ];
            });

        return response()->json(['data' => [
            'leg' => $segment->leg,
            'flight_id' => $segment->flight_id,
            'seat_rule' => $rule,
            'seat_qty' => (int) ($booking->pax['ADT'] ?? 0) + (int) ($booking->pax['CHD'] ?? 0),
            'selected' => $segment->hold?->seats->pluck('id') ?? [],
            'seats' => $seats,
        ]]);
    }

    /** purchasable extras for the booking's routes — seat fees excluded */
    public function extras(string $pnr, Request $request): JsonResponse
    {
        $booking = $this->resolve($pnr, $request)->loadMissing('segments.flight');
        $routeIds = $booking->segments->pluck('flight.route_id')->unique()->values();

        $ancillaries = Ancillary::query()->withoutGlobalScopes()
            ->where('company_id', $booking->company_id)
            ->where('status', 'active')
            ->where('category', '!=', 'seat_fee')
            ->with(['prices' => fn ($p) => $p->withoutGlobalScopes()->where('status', 'active')
                ->whereNull('seat_type')
                ->where(fn ($q) => $q->whereIn('route_id', $routeIds)->orWhereNull('route_id'))])
            ->orderBy('category')->orderBy('name')->get();

        $items = [];
        foreach ($ancillaries as $a) {
            $unit = $a->prices->sortBy('route_id')->first()?->amount_minor;
            if ($unit === null) {
                continue;
            }
            $items[] = [
                'id' => $a->id,
                'code' => $a->code,
                'name' => $a->name,
                'category' => $a->category,
                'unit_minor' => $unit,
            ];
        }

        return response()->json(['data' => $items, 'meta' => ['currency_code' => $booking->currency_code]]);
    }

    public function ancillaries(string $pnr, BookingAncillariesRequest $request): BookingResource
    {
        return new BookingResource($this->bookings->setAncillaries(
            $this->resolve($pnr, $request),
            $request->validated()['items'],
        ));
    }

    public function payment(string $pnr, Request $request): BookingResource
    {
        $request->validate(['method' => ['required', 'string', 'max:40']]);

        return new BookingResource($this->bookings->choosePayment(
            $this->resolve($pnr, $request), $request->string('method')->toString(),
        ));
    }

    /** restart a lapsed/expired hold → draft */
    public function restart(string $pnr, Request $request): BookingResource
    {
        return new BookingResource($this->bookings->restart($this->resolve($pnr, $request)));
    }

    public function cancel(string $pnr, Request $request): BookingResource
    {
        return new BookingResource($this->bookings->cancel(
            $this->resolve($pnr, $request), $request->user(), 'guest cancel',
        ));
    }

    /** pnr + token → booking (guest auth) */
    private function resolve(string $pnr, Request $request): Booking
    {
        $booking = Booking::query()->withoutGlobalScopes()
            ->where('pnr', strtoupper($pnr))
            ->with(['segments.flight.route.origin', 'segments.flight.route.destination', 'segments.fareFamily', 'segments.hold.seats', 'passengers', 'ancillaries.ancillary'])
            ->firstOrFail();

        $token = $request->query('token') ?? $request->header('X-Booking-Token');
        abort_unless(
            ($request->user() !== null && $booking->user_id === $request->user()->id)
                || (is_string($token) && hash_equals($booking->access_token, $token)),
            403, 'Booking token required.'
        );

        return $booking;
    }
}
