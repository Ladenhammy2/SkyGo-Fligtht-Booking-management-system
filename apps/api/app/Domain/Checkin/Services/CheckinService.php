<?php

declare(strict_types=1);

namespace App\Domain\Checkin\Services;

use App\Domain\Booking\Enums\BookingStatus;
use App\Domain\Booking\Enums\PaxType;
use App\Domain\Checkin\Enums\FlightCheckinStatus;
use App\Domain\Checkin\Enums\PaxCheckinStatus;
use App\Domain\Checkin\Events\CheckinUpdated;
use App\Domain\Network\Enums\FlightSeatStatus;
use App\Domain\Tickets\CouponStatus;
use App\Domain\Tickets\TicketStatus;
use App\Models\BookingPassenger;
use App\Models\BookingSegment;
use App\Models\Flight;
use App\Models\FlightCheckin;
use App\Models\FlightSeat;
use App\Models\PaxCheckin;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Departure-control check-in core — one engine serving the staff desk,
 * mobile self-service and (later) kiosk.
 *
 * Rules:
 *  - window: dep − open_hours … dep − close_minutes (config/checkin.php)
 *  - one check-in row per passenger per segment (DB unique)
 *  - seat claims are atomic conditional updates; held seats on the
 *    booking's own hold are preferentially consumed
 *  - INF pax check in linked to an adult — no seat, pass still issued
 *  - missing document_no → docs_incomplete (no pass until verified)
 */
final class CheckinService
{
    public function __construct(private readonly BcbpBuilder $bcbp) {}

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} [opens, closes] UTC */
    public function window(Flight $flight): array
    {
        $dep = CarbonImmutable::instance($flight->dep_at_utc);

        return [
            $dep->subHours((int) config('checkin.open_hours', 24)),
            $dep->subMinutes((int) config('checkin.close_minutes', 60)),
        ];
    }

    public function withinWindow(Flight $flight): bool
    {
        [$open, $close] = $this->window($flight);
        $now = CarbonImmutable::now('UTC');

        return $now->gte($open) && $now->lte($close);
    }

    public function session(Flight $flight): ?FlightCheckin
    {
        return FlightCheckin::query()->where('flight_id', $flight->id)->first();
    }

    /** Open (or return the open) desk session for a flight. */
    public function open(Flight $flight, ?User $actor = null): FlightCheckin
    {
        $existing = $this->session($flight);
        if ($existing !== null) {
            abort_if($existing->status === FlightCheckinStatus::Closed, 422, 'Check-in is closed for this flight.');

            return $existing;
        }

        try {
            return FlightCheckin::query()->create([
                'company_id' => $flight->company_id,
                'flight_id' => $flight->id,
                'status' => FlightCheckinStatus::Open,
                'opened_at' => now('UTC'),
                'opened_by' => $actor?->id,
            ]);
        } catch (UniqueConstraintViolationException) {
            // raced another opener — the committed session wins
            return $this->session($flight) ?? throw abort(500);
        }
    }

    /**
     * Check one passenger into a segment. Mobile passes a desired seat
     * (or null → auto-assign); staff may also tick the counter checklist.
     */
    public function checkIn(
        BookingSegment $segment,
        BookingPassenger $pax,
        ?int $flightSeatId = null,
        ?User $actor = null,
        int $bags = 0,
        bool $idVerified = false,
    ): PaxCheckin {
        $segment->loadMissing('flight.route', 'booking.passengers', 'hold.seats');
        $booking = $segment->booking;
        $flight = $segment->flight;
        abort_if($booking === null || $flight === null, 404);
        abort_if((int) $pax->booking_id !== (int) $booking->id, 422, 'Passenger is not on this booking.');

        $this->guardTicket($segment, $pax);

        [$open, $close] = $this->window($flight);
        abort_if($this->withinWindow($flight) === false, 422,
            'Check-in opens '.$open->toIso8601String().' and closes '.$close->toIso8601String().' (UTC).');

        abort_if(
            PaxCheckin::query()
                ->where('booking_segment_id', $segment->id)
                ->where('booking_passenger_id', $pax->id)
                ->exists(),
            422, 'Passenger is already checked in on this flight.');

        $session = $this->open($flight, $actor);
        abort_if($session->status === FlightCheckinStatus::Closed, 422, 'Check-in is closed for this flight.');

        return DB::transaction(function () use ($segment, $pax, $flightSeatId, $actor, $bags, $idVerified, $session, $flight): PaxCheckin {
            $isInfant = $pax->type === PaxType::INF;

            $seatId = null;
            if (! $isInfant) {
                $seat = $flightSeatId !== null
                    ? $this->claimSeat($segment, $flightSeatId)
                    : $this->autoAssign($segment);
                $seatId = $seat->id;
            }

            $linkedAdult = $isInfant ? $this->infantAdult($pax) : null;
            abort_if($isInfant && $linkedAdult === null, 422, 'Infant requires an accompanying adult on the booking.');

            $checkin = PaxCheckin::query()->create([
                'company_id' => $flight->company_id,
                'flight_checkin_id' => $session->id,
                'booking_segment_id' => $segment->id,
                'booking_passenger_id' => $pax->id,
                'flight_seat_id' => $seatId,
                'linked_adult_id' => $linkedAdult?->id,
                'status' => $this->initialStatus($pax, $idVerified),
                'baggage_count' => $bags,
                'id_verified' => $idVerified,
                'bag_added' => $bags > 0,
                'created_by' => $actor?->id,
            ]);

            if ($checkin->status === PaxCheckinStatus::CheckedIn) {
                $this->issuePass($checkin);
            }

            $this->touch($flight);

            $checkin->load(['pass', 'seat', 'passenger']);

            return $checkin;
        });
    }

    /** Staff seat override — conflict-checked, reason audited on the row. */
    public function assignSeat(PaxCheckin $checkin, int $flightSeatId, ?string $reason, ?User $actor): PaxCheckin
    {
        abort_if($checkin->status !== PaxCheckinStatus::CheckedIn
            && $checkin->status !== PaxCheckinStatus::DocsIncomplete, 422, 'Only checked-in passengers can be reseated.');
        abort_if($checkin->passenger?->type === PaxType::INF, 422, 'Infants share the adult seat.');
        $segment = $checkin->segment;
        if ($segment === null) {
            abort(500, 'Check-in row lost its segment.');
        }

        return DB::transaction(function () use ($checkin, $segment, $flightSeatId, $reason, $actor): PaxCheckin {
            $seat = $this->claimSeat($segment, $flightSeatId);

            if ($checkin->flight_seat_id !== null) {
                $this->releaseSeat((int) $checkin->flight_seat_id);
            }

            $checkin->forceFill([
                'flight_seat_id' => $seat->id,
                'seat_override_reason' => $reason,
                'override_by' => $actor?->id,
            ])->save();

            $pass = $checkin->pass;
            if ($pass !== null && $pass->voided_at === null) {
                $checkin->load('seat');
                $pass->forceFill(['bcbp' => $this->bcbp->build($checkin)])->save();
            }

            $flight = $segment->flight;
            if ($flight !== null) {
                $this->touch($flight);
            }

            $checkin->load(['pass', 'seat']);

            return $checkin;
        });
    }

    /**
     * Counter checklist: id_verified / bag_added / baggage_count.
     *
     * @param  array<string, mixed>  $flags
     */
    public function setChecklist(PaxCheckin $checkin, array $flags): PaxCheckin
    {
        abort_if(in_array($checkin->status, [PaxCheckinStatus::Boarded, PaxCheckinStatus::Offloaded], true),
            422, 'Checklist is locked for this passenger.');

        $checkin->fill(array_intersect_key($flags, array_flip(['id_verified', 'bag_added', 'baggage_count'])));
        if ($checkin->id_verified && $checkin->status === PaxCheckinStatus::DocsIncomplete) {
            $checkin->status = PaxCheckinStatus::CheckedIn;
        }
        $checkin->save();

        if ($checkin->status === PaxCheckinStatus::CheckedIn && $checkin->pass === null) {
            $this->issuePass($checkin);
        }

        $flight = $checkin->segment?->flight;
        if ($flight !== null) {
            $this->touch($flight);
        }
        $checkin->load('pass');

        return $checkin;
    }

    /** Offload (or no-show): offloaded releases seat + voids the pass; no-show keeps the seat. */
    public function offload(PaxCheckin $checkin, bool $noShow = false): PaxCheckin
    {
        abort_if($checkin->status === PaxCheckinStatus::Boarded, 422, 'Passenger is already boarded.');

        return DB::transaction(function () use ($checkin, $noShow): PaxCheckin {
            if (! $noShow && $checkin->flight_seat_id !== null) {
                $this->releaseSeat((int) $checkin->flight_seat_id);
                $checkin->flight_seat_id = null;
            }
            $checkin->pass?->forceFill(['voided_at' => now('UTC')])->save();
            $checkin->status = $noShow ? PaxCheckinStatus::NoShow : PaxCheckinStatus::Offloaded;
            $checkin->save();

            $flight = $checkin->segment?->flight;
            if ($flight !== null) {
                $this->touch($flight);
            }
            $checkin->load('pass');

            return $checkin;
        });
    }

    /** Staff issue/reissue of a boarding pass for a checked-in pax. */
    public function issuePass(PaxCheckin $checkin): PaxCheckin
    {
        abort_if($checkin->status !== PaxCheckinStatus::CheckedIn, 422, 'Passenger is not ready for a boarding pass.');
        if ($checkin->pass !== null && $checkin->pass->voided_at === null) {
            return $checkin;
        }

        $checkin->loadMissing(['passenger.booking', 'segment.flight.route.origin', 'segment.flight.route.destination', 'segment.flight.route.airline', 'seat', 'segment.bookingClass']);

        $checkin->pass()->updateOrCreate(
            ['pax_checkin_id' => $checkin->id],
            [
                'company_id' => $checkin->company_id,
                'pass_no' => 'BP'.str_pad((string) $checkin->id, 10, '0', STR_PAD_LEFT),
                'bcbp' => $this->bcbp->build($checkin),
                'issued_at' => now('UTC'),
                'voided_at' => null,
            ],
        );

        return $checkin;
    }

    /**
     * Complete closes the session + returns the closure reconciliation.
     *
     * @return array<string, int>
     */
    public function complete(FlightCheckin $session, ?User $actor): array
    {
        $closed = FlightCheckin::query()
            ->where('id', $session->id)
            ->where('status', FlightCheckinStatus::Open->value)
            ->update([
                'status' => FlightCheckinStatus::Closed->value,
                'closed_at' => now('UTC'),
                'closed_by' => $actor?->id,
            ]) === 1;
        abort_unless($closed, 422, 'Check-in was already completed.');

        $flight = $session->flight;
        if ($flight === null) {
            abort(500, 'Session lost its flight.');
        }
        $recon = $this->reconciliation($flight);
        app(PnrExporter::class)->export($flight, $recon);
        CheckinUpdated::dispatch($flight->id, $flight->company_id, $recon['checked_in'], $recon['boarded'], true);

        return $recon;
    }

    /**
     * Desk rows: every passenger on confirmed segments for this flight,
     * left-joined to their check-in/pass (unchecked → to_process).
     *
     * @return array{rows: list<array<string, mixed>>, summary: array<string, int>}
     */
    public function desk(Flight $flight): array
    {
        $segments = BookingSegment::query()
            ->where('flight_id', $flight->id)
            ->whereHas('booking', fn ($q) => $q->where('status', BookingStatus::Confirmed->value))
            ->with(['booking.passengers' => fn ($q) => $q->orderBy('seq'), 'bookingClass'])
            ->get();

        $checkins = PaxCheckin::query()
            ->whereIn('booking_segment_id', $segments->pluck('id'))
            ->with(['pass', 'seat', 'linkedAdult'])
            ->get()
            ->keyBy(fn (PaxCheckin $pc) => $pc->booking_segment_id.'-'.$pc->booking_passenger_id);

        $rows = [];
        foreach ($segments as $segment) {
            $booking = $segment->booking;
            if ($booking === null) {
                continue;
            }
            foreach ($booking->passengers as $pax) {
                /** @var PaxCheckin|null $pc */
                $pc = $checkins->get($segment->id.'-'.$pax->id);
                $rows[] = [
                    'pax_checkin_id' => $pc?->id,
                    'booking_segment_id' => $segment->id,
                    'booking_passenger_id' => $pax->id,
                    'pnr' => $booking->pnr,
                    'first_name' => $pax->first_name,
                    'last_name' => $pax->last_name,
                    'type' => $pax->type->value,
                    'cabin' => $segment->bookingClass?->cabin->value,
                    'status' => $pc === null ? 'to_process' : $pc->status->value,
                    'seat' => $pc?->seat?->seatNumber(),
                    'flight_seat_id' => $pc?->flight_seat_id,
                    'baggage_count' => $pc === null ? 0 : $pc->baggage_count,
                    'id_verified' => $pc !== null && $pc->id_verified,
                    'bag_added' => $pc !== null && $pc->bag_added,
                    'pass_no' => $pc?->pass?->pass_no,
                    'pass_issued' => $pc?->pass !== null && $pc->pass->voided_at === null,
                    'linked_adult' => $pc?->linkedAdult === null ? null
                        : trim($pc->linkedAdult->first_name.' '.$pc->linkedAdult->last_name),
                    'linked_adult_id' => $pc?->linked_adult_id,
                    'document_no' => $pax->document_no,
                    'boarded_at' => $pc?->boarded_at?->toIso8601String(),
                    'seat_override_reason' => $pc?->seat_override_reason,
                ];
            }
        }

        return ['rows' => $rows, 'summary' => $this->reconciliation($flight)];
    }

    /**
     * Closure reconciliation — booked vs processed, by state.
     *
     * @return array<string, int>
     */
    public function reconciliation(Flight $flight): array
    {
        $segmentIds = BookingSegment::query()
            ->where('flight_id', $flight->id)
            ->whereHas('booking', fn ($q) => $q->where('status', BookingStatus::Confirmed->value))
            ->pluck('id');

        $booked = (int) BookingPassenger::query()
            ->whereHas('booking.segments', fn ($q) => $q->whereIn('id', $segmentIds))
            ->count();

        $byStatus = PaxCheckin::query()
            ->whereIn('booking_segment_id', $segmentIds)
            ->selectRaw('status, count(*) as n')
            ->groupBy('status')
            ->pluck('n', 'status');

        $get = fn (string $s): int => (int) ($byStatus[$s] ?? 0);
        $processed = (int) $byStatus->sum();

        return [
            'booked' => $booked,
            'checked_in' => $get('checked_in') + $get('boarded'),
            'boarded' => $get('boarded'),
            'to_process' => max(0, $booked - $processed),
            'docs_incomplete' => $get('docs_incomplete'),
            'no_show' => $get('no_show'),
            'offloaded' => $get('offloaded'),
            'passes' => (int) PaxCheckin::query()
                ->whereIn('booking_segment_id', $segmentIds)
                ->whereHas('pass', fn ($q) => $q->whereNull('voided_at'))
                ->count(),
        ];
    }

    /**
     * Seat cells for the desk/self-service mini grid.
     *
     * @return array<int, array<string, mixed>>
     */
    public function grid(Flight $flight, ?BookingSegment $segment = null): array
    {
        $segment?->loadMissing('hold.seats');
        $ownHold = $segment?->hold?->seats->pluck('id')->all() ?? [];

        return FlightSeat::query()
            ->where('flight_id', $flight->id)
            ->orderBy('row_number')->orderBy('column_index')
            ->get()
            ->map(function (FlightSeat $s) use ($ownHold): array {
                $state = match (true) {
                    in_array($s->id, $ownHold, true) && $s->status === FlightSeatStatus::Held => 'held_own',
                    $s->status === FlightSeatStatus::Available => 'available',
                    default => 'unavailable',
                };

                return [
                    'id' => $s->id,
                    'row' => $s->row_number,
                    'col' => $s->column_index,
                    'label' => $s->seatNumber(),
                    'kind' => $s->kind->value,
                    'cabin' => $s->cabin?->value,
                    'seat_type' => $s->seat_type?->value,
                    'state' => $state,
                ];
            })->values()->all();
    }

    /**
     * Per-segment eligibility card for the manage/mobile flow.
     *
     * @return array<string, mixed>
     */
    public function eligibility(BookingSegment $segment): array
    {
        $flight = $segment->flight;
        abort_if($flight === null, 500, 'Segment lost its flight.');
        [$open, $close] = $this->window($flight);

        return [
            'booking_segment_id' => $segment->id,
            'flight_number' => $flight->flight_number,
            'opens_at' => $open->toIso8601String(),
            'closes_at' => $close->toIso8601String(),
            'open' => $this->withinWindow($flight),
        ];
    }

    private function guardTicket(BookingSegment $segment, BookingPassenger $pax): void
    {
        $booking = $segment->booking;
        abort_if($booking === null, 422, 'Segment has no booking.');
        $valid = $booking->tickets()
            ->where('booking_passenger_id', $pax->id)
            ->where('status', TicketStatus::Issued->value)
            ->whereHas('coupons', fn ($q) => $q
                ->where('booking_segment_id', $segment->id)
                ->where('status', CouponStatus::Open->value))
            ->exists();
        abort_unless($valid, 422, 'Ticket not valid for check-in on this flight.');
    }

    /** Atomic claim: available seat, or a seat held on this booking's own hold. */
    private function claimSeat(BookingSegment $segment, int $flightSeatId): FlightSeat
    {
        $seat = FlightSeat::query()->find($flightSeatId);
        abort_if($seat === null || (int) $seat->flight_id !== (int) $segment->flight_id, 422, 'Seat is not on this flight.');
        abort_if($seat->kind->value !== 'seat', 422, 'Not a passenger seat.');

        $claimed = DB::table('flight_seats')->where('id', $seat->id)
            ->where('status', FlightSeatStatus::Available->value)
            ->update(['status' => FlightSeatStatus::Occupied->value, 'updated_at' => now('UTC')]) === 1;

        if (! $claimed) {
            // Booking-selected seat parked on this segment's hold ('held'
            // pre-payment, 'occupied' post-confirm). The pivot row is the
            // claim token: the DELETE serializes concurrent claimants —
            // exactly one wins — then ownership moves to the check-in.
            $segment->loadMissing('hold.seats');
            $holdId = $segment->hold?->id;
            $claimed = $holdId !== null
                && DB::table('hold_seats')
                    ->where('hold_id', $holdId)
                    ->where('flight_seat_id', $seat->id)
                    ->delete() === 1;
            if ($claimed) {
                DB::table('flight_seats')->where('id', $seat->id)
                    ->where('status', FlightSeatStatus::Held->value)
                    ->update(['status' => FlightSeatStatus::Occupied->value, 'updated_at' => now('UTC')]);
            }
        }

        abort_unless($claimed, 422, 'Seat '.$seat->seatNumber().' is no longer available — pick another.');

        return $seat;
    }

    /** Prefer the booking's own held seats, else first available in cabin, else any. */
    private function autoAssign(BookingSegment $segment): FlightSeat
    {
        $segment->loadMissing('hold.seats');
        $holdSeat = $segment->hold?->seats->first();
        if ($holdSeat !== null) {
            return $this->claimSeat($segment, (int) $holdSeat->id);
        }

        $seat = FlightSeat::query()
            ->where('flight_id', $segment->flight_id)
            ->where('status', FlightSeatStatus::Available->value)
            ->where('kind', 'seat')
            ->orderBy('row_number')->orderBy('column_index')
            ->first();
        abort_if($seat === null, 422, 'No seats left to assign.');

        return $this->claimSeat($segment, (int) $seat->id);
    }

    private function releaseSeat(int $flightSeatId): void
    {
        DB::table('flight_seats')->where('id', $flightSeatId)
            ->update(['status' => FlightSeatStatus::Available->value, 'updated_at' => now('UTC')]);
    }

    private function infantAdult(BookingPassenger $pax): ?BookingPassenger
    {
        return $pax->booking?->passengers
            ?->where('type', PaxType::from(config('checkin.infant_adult_type', 'ADT')))
            ->first();
    }

    private function initialStatus(BookingPassenger $pax, bool $idVerified): PaxCheckinStatus
    {
        return ($pax->document_no === null || $pax->document_no === '') && ! $idVerified
            ? PaxCheckinStatus::DocsIncomplete
            : PaxCheckinStatus::CheckedIn;
    }

    private function touch(Flight $flight): void
    {
        $recon = $this->reconciliation($flight);
        CheckinUpdated::dispatch($flight->id, $flight->company_id, $recon['checked_in'], $recon['boarded']);
    }
}
