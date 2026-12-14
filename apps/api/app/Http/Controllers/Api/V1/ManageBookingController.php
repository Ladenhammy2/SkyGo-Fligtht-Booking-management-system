<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Ancillaries\Services\AncillaryService;
use App\Domain\Checkin\Services\CheckinService;
use App\Domain\Operations\Enums\DisruptionBookingStatus;
use App\Domain\Operations\Services\DisruptionService;
use App\Domain\Servicing\Services\ManageAccessService;
use App\Domain\Servicing\Services\RefundService;
use App\Domain\Servicing\Services\ServicingService;
use App\Http\Controllers\Controller;
use App\Http\Resources\BookingResource;
use App\Models\Booking;
use App\Models\DisruptionBooking;
use App\Models\PaxCheckin;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;

/**
 * Self-serve "manage my booking": pnr+surname is the knowledge
 * credential (uniform 404s, hard-throttled at the route), the booking
 * access_token carries reads/low-risk edits, and money-moving actions
 * additionally need an email-OTP-verified manage_token.
 */
class ManageBookingController extends Controller
{
    public function __construct(
        private ServicingService $servicing,
        private ManageAccessService $access,
        private RefundService $refunds,
        private AncillaryService $ancillaries,
        private DisruptionService $disruptions,
        private CheckinService $checkins,
    ) {}

    /** pnr + surname → booking + access_token. Uniform 404, always. */
    public function lookup(Request $request): JsonResponse
    {
        $data = Validator::validate($request->all(), [
            'pnr' => 'required|string|size:6',
            'surname' => 'required|string|max:80',
        ]);

        $booking = $this->access->lookup($data['pnr'], $data['surname']);
        abort_if($booking === null, 404, 'Booking not found — check the PNR and surname.');

        return response()->json(['data' => new BookingResource(
            $booking->loadMissing([
                'segments.flight.route.origin', 'segments.flight.route.destination',
                'segments.bookingClass', 'segments.hold.seats', 'passengers',
                'ancillaries.ancillary', 'statusEvents',
            ]),
        )]);
    }

    /** Send a verification code to the contact email. Always 200. */
    public function sendOtp(Request $request): JsonResponse
    {
        $data = Validator::validate($request->all(), [
            'pnr' => 'required|string|size:6',
            'surname' => 'required|string|max:80',
        ]);

        $booking = $this->access->lookup($data['pnr'], $data['surname']);
        if ($booking !== null) {
            $this->access->sendOtp($booking);
        }

        return response()->json(['sent' => true]);
    }

    /** code → manage_token (60min bearer for sensitive actions). */
    public function verifyOtp(Request $request): JsonResponse
    {
        $data = Validator::validate($request->all(), [
            'pnr' => 'required|string|size:6',
            'surname' => 'required|string|max:80',
            'code' => 'required|string|size:6',
        ]);

        $booking = $this->access->lookup($data['pnr'], $data['surname']);
        abort_if($booking === null, 404, 'Booking not found — check the PNR and surname.');
        $token = $this->access->verifyOtp($booking, $data['code']);
        abort_if($token === null, 422, 'Invalid or expired code.');

        return response()->json(['manage_token' => $token]);
    }

    public function contacts(string $pnr, Request $request): BookingResource
    {
        $booking = $this->resolve($pnr, $request);
        $data = Validator::validate($request->all(), [
            'contact_email' => 'nullable|email|max:190',
            'contact_phone' => 'nullable|string|max:40',
        ]);

        return new BookingResource($this->servicing->updateContacts(
            $booking, $data['contact_email'] ?? null, $data['contact_phone'] ?? null
        )->loadMissing($this->loads()));
    }

    public function assistance(string $pnr, Request $request): JsonResponse
    {
        $booking = $this->resolve($pnr, $request);
        $data = Validator::validate($request->all(), [
            'passenger_id' => 'required|integer',
            'assistance' => 'nullable|string|max:200',
        ]);
        $pax = $this->servicing->updateAssistance($booking, (int) $data['passenger_id'], $data['assistance'] ?? null);

        return response()->json(['data' => [
            'id' => $pax->id, 'assistance' => $pax->assistance,
        ]]);
    }

    /** Post-confirm seat re-pick on the same flight. */
    public function seats(string $pnr, Request $request): BookingResource
    {
        $booking = $this->resolve($pnr, $request);
        $data = Validator::validate($request->all(), [
            'leg' => 'required|integer|min:0|max:5',
            'seat_ids' => 'required|array|min:1',
            'seat_ids.*' => 'integer',
        ]);

        return new BookingResource($this->servicing->changeSeats(
            $booking, (int) $data['leg'], array_values(array_map('intval', $data['seat_ids']))
        )->loadMissing($this->loads()));
    }

    /** Post-confirm extras — returns the payment to collect, if any. */
    public function ancillaries(string $pnr, Request $request): JsonResponse
    {
        $booking = $this->resolve($pnr, $request);
        $this->access->assertActionScope($booking, $request);
        $data = Validator::validate($request->all(), [
            'items' => 'required|array|min:1|max:40',
            'items.*.ancillary_id' => 'required|integer',
            'items.*.qty' => 'nullable|integer|min:1|max:9',
            'items.*.booking_segment_id' => 'nullable|integer',
            'items.*.booking_passenger_id' => 'nullable|integer',
        ]);

        [$fresh, $payment] = $this->servicing->addAncillaries($booking, $data['items']);

        return response()->json([
            'data' => new BookingResource($fresh->loadMissing($this->loads())),
            'payment' => $payment !== null ? [
                'reference' => $payment->reference,
                'amount_minor' => $payment->amount_minor,
                'redirect_url' => $payment->meta['redirect_url'] ?? null,
            ] : null,
        ], 201);
    }

    /** Void an issued EMD inside its void window — full refund. */
    public function ancillaryVoid(string $pnr, int $line, Request $request): JsonResponse
    {
        $booking = $this->resolve($pnr, $request);
        $this->access->assertActionScope($booking, $request);
        $data = Validator::validate($request->all(), [
            'method' => 'nullable|in:provider,manual,voucher',
        ]);
        $row = $booking->ancillaries()->whereKey($line)->firstOrFail();
        $refund = $this->ancillaries->voidLine($row, $request->user(), $data['method'] ?? 'provider');

        return response()->json([
            'data' => new BookingResource($booking->refresh()->loadMissing($this->loads())),
            'refund' => $refund !== null ? [
                'reference' => $refund->reference, 'amount_minor' => $refund->amount_minor,
                'status' => $refund->status->value,
            ] : null,
        ]);
    }

    /** Refund an issued EMD — refundable products only. */
    public function ancillaryRefund(string $pnr, int $line, Request $request): JsonResponse
    {
        $booking = $this->resolve($pnr, $request);
        $this->access->assertActionScope($booking, $request);
        $data = Validator::validate($request->all(), [
            'method' => 'nullable|in:provider,manual,voucher',
        ]);
        $row = $booking->ancillaries()->whereKey($line)->firstOrFail();
        $refund = $this->ancillaries->refundLine($row, $request->user(), $data['method'] ?? 'provider');

        return response()->json([
            'data' => new BookingResource($booking->refresh()->loadMissing($this->loads())),
            'refund' => $refund !== null ? [
                'reference' => $refund->reference, 'amount_minor' => $refund->amount_minor,
                'status' => $refund->status->value,
            ] : null,
        ]);
    }

    /** Price a flight change — no mutation. */
    public function changeQuote(string $pnr, Request $request): JsonResponse
    {
        $booking = $this->resolve($pnr, $request);
        $data = Validator::validate($request->all(), [
            'leg' => 'required|integer|min:0|max:5',
            'flight_id' => 'required|integer',
            'booking_class_id' => 'required|integer',
        ]);

        return response()->json(['data' => $this->servicing->quoteChange(
            $booking, (int) $data['leg'], (int) $data['flight_id'], (int) $data['booking_class_id'],
        )]);
    }

    /** Apply a flight change — one tx, money settles after. */
    public function change(string $pnr, Request $request): JsonResponse
    {
        $booking = $this->resolve($pnr, $request);
        $this->access->assertActionScope($booking, $request);
        $data = Validator::validate($request->all(), [
            'leg' => 'required|integer|min:0|max:5',
            'flight_id' => 'required|integer',
            'booking_class_id' => 'required|integer',
        ]);

        $r = $this->servicing->applyChange(
            $booking, (int) $data['leg'], (int) $data['flight_id'], (int) $data['booking_class_id'],
            $request->user(),
        );

        return response()->json([
            'data' => new BookingResource($r['booking']->loadMissing($this->loads())),
            'due_minor' => $r['due_minor'],
            'payment' => $r['payment'] !== null ? [
                'reference' => $r['payment']->reference,
                'amount_minor' => $r['payment']->amount_minor,
                'redirect_url' => $r['payment']->meta['redirect_url'] ?? null,
            ] : null,
            'refund' => $r['refund'] !== null ? [
                'reference' => $r['refund']->reference,
                'amount_minor' => $r['refund']->amount_minor,
                'status' => $r['refund']->status->value,
            ] : null,
        ]);
    }

    /** What a full cancellation would return right now. */
    public function refundability(string $pnr, Request $request): JsonResponse
    {
        $booking = $this->resolve($pnr, $request);

        return response()->json(['data' => $this->refunds->refundability($booking)]);
    }

    /** Cancel — releases inventory, opens the rule-computed refund. */
    public function cancel(string $pnr, Request $request): JsonResponse
    {
        $booking = $this->resolve($pnr, $request);
        $this->access->assertActionScope($booking, $request);
        $data = Validator::validate($request->all(), [
            'reason' => 'nullable|string|max:200',
            'method' => 'nullable|in:provider,voucher,manual',
        ]);

        [$fresh, $refund] = $this->servicing->cancelBooking($booking, $request->user(), $data['reason'] ?? null);

        return response()->json([
            'data' => new BookingResource($fresh->loadMissing($this->loads())),
            'refund' => $refund !== null ? [
                'reference' => $refund->reference,
                'amount_minor' => $refund->amount_minor,
                'status' => $refund->status->value,
            ] : null,
        ]);
    }

    /** Request a refund without cancelling (e.g. voucher credit). */
    public function refund(string $pnr, Request $request): JsonResponse
    {
        $booking = $this->resolve($pnr, $request);
        $this->access->assertActionScope($booking, $request);
        $data = Validator::validate($request->all(), [
            'amount_minor' => 'nullable|integer|min:1',
            'reason' => 'nullable|string|max:200',
            'method' => 'nullable|in:provider,voucher,manual',
        ]);

        $r = $this->refunds->request(
            $booking, $request->user(), (int) ($data['amount_minor'] ?? 0),
            $data['reason'] ?? 'customer request', 'full',
            $data['method'] ?? 'provider',
        );

        return response()->json([
            'refund' => $r !== null ? [
                'reference' => $r->reference,
                'amount_minor' => $r->amount_minor,
                'status' => $r->status->value,
            ] : null,
        ]);
    }

    /**
     * Disruption offer for this booking — the open case row, what
     * happened to the flight, and the rebook options on the table.
     */
    public function disruption(string $pnr, Request $request): JsonResponse
    {
        $booking = $this->resolve($pnr, $request);
        $row = $this->disruptionRow($booking);
        if ($row === null) {
            return response()->json(['data' => null]);
        }
        $d = $row->disruption;
        if ($d === null) {
            abort(404);
        }
        $d->loadMissing('flight.route.origin', 'flight.route.destination');
        $resolvable = in_array($row->status->value, DisruptionBookingStatus::resolvable(), true);

        return response()->json(['data' => [
            'row_id' => $row->id,
            'kind' => $d->kind->value,
            'reason' => $d->reason,
            'delay_minutes' => $d->delay_minutes,
            'flight' => [
                'id' => $d->flight?->id,
                'flight_number' => $d->flight?->flight_number,
                'dep_at_utc' => $d->flight?->dep_at_utc?->toIso8601String(),
                'est_dep_at_utc' => $d->flight?->est_dep_at_utc?->toIso8601String(),
                'origin' => $d->flight?->route?->origin?->iata_code,
                'destination' => $d->flight?->route?->destination?->iata_code,
            ],
            'resolvable' => $resolvable,
            'options' => $resolvable ? $this->disruptions->options($row) : [],
            'refundable_minor' => $this->refunds->refundability($booking)['refundable_minor'],
        ]]);
    }

    /** Self-service rebook onto an offered alternative. */
    public function disruptionRebook(string $pnr, Request $request): JsonResponse
    {
        $booking = $this->resolve($pnr, $request);
        $this->access->assertActionScope($booking, $request);
        $data = Validator::validate($request->all(), [
            'flight_id' => 'required|integer',
        ]);
        $row = $this->disruptionRow($booking);
        abort_if($row === null, 422, 'No open disruption on this booking.');

        $fresh = $this->disruptions->rebook($row, (int) $data['flight_id'], $request->user());

        return response()->json([
            'data' => new BookingResource($fresh->loadMissing($this->loads())),
        ]);
    }

    /** Self-service involuntary refund — provider rail or voucher. */
    public function disruptionRefund(string $pnr, Request $request): JsonResponse
    {
        $booking = $this->resolve($pnr, $request);
        $this->access->assertActionScope($booking, $request);
        $data = Validator::validate($request->all(), [
            'method' => 'nullable|in:provider,voucher',
        ]);
        $row = $this->disruptionRow($booking);
        abort_if($row === null, 422, 'No open disruption on this booking.');

        [$fresh, $refund] = $this->disruptions->refund(
            $row, (string) ($data['method'] ?? 'provider'), $request->user(),
        );

        return response()->json([
            'data' => new BookingResource($fresh->loadMissing($this->loads())),
            'refund' => $refund !== null ? [
                'reference' => $refund->reference,
                'amount_minor' => $refund->amount_minor,
                'status' => $refund->status->value,
            ] : null,
        ]);
    }

    /** This booking's live row on an open disruption, if any. */
    /** Check-in eligibility: per-segment window + already-checked pax. */
    public function checkin(string $pnr, Request $request): JsonResponse
    {
        $booking = $this->resolve($pnr, $request);

        $checked = PaxCheckin::query()
            ->whereIn('booking_segment_id', $booking->segments->pluck('id'))
            ->with(['pass', 'seat'])
            ->get()
            ->keyBy(fn ($pc) => $pc->booking_segment_id.'-'.$pc->booking_passenger_id);

        return response()->json(['data' => [
            'segments' => $booking->segments->map(function ($seg) use ($booking, $checked) {
                $elig = $this->checkins->eligibility($seg);
                $elig['origin'] = $seg->flight->route->origin->iata_code ?? null;
                $elig['destination'] = $seg->flight->route->destination->iata_code ?? null;
                $elig['dep_at_utc'] = $seg->flight?->dep_at_utc->toIso8601String();
                $elig['passengers'] = $booking->passengers->map(function ($p) use ($seg, $checked) {
                    /** @var PaxCheckin|null $pc */
                    $pc = $checked->get($seg->id.'-'.$p->id);

                    return [
                        'booking_passenger_id' => $p->id,
                        'first_name' => $p->first_name,
                        'last_name' => $p->last_name,
                        'type' => $p->type->value,
                        'document_no' => $p->document_no,
                        'checkin' => $pc === null ? null : [
                            'id' => $pc->id,
                            'status' => $pc->status->value,
                            'seat' => $pc->seat?->seatNumber(),
                            'pass_no' => $pc->pass?->pass_no,
                            'bcbp' => $pc->pass?->bcbp,
                            'qr' => $pc->pass === null ? null : $this->qr($pc->pass->bcbp),
                            'boarded' => $pc->status->value === 'boarded',
                        ],
                    ];
                })->all();

                return $elig;
            })->all(),
        ]]);
    }

    /** Self check-in: {segment_id, passengers: [{id, flight_seat_id?}]}. */
    public function checkinSubmit(string $pnr, Request $request): JsonResponse
    {
        $booking = $this->resolve($pnr, $request);
        $data = Validator::validate($request->all(), [
            'booking_segment_id' => 'required|integer',
            'passengers' => 'required|array|min:1',
            'passengers.*.id' => 'required|integer',
            'passengers.*.flight_seat_id' => 'nullable|integer',
            'passengers.*.baggage_count' => 'nullable|integer|min:0|max:9',
            'passengers.*.document_no' => 'nullable|string|max:40',
        ]);

        $segment = $booking->segments->firstWhere('id', (int) $data['booking_segment_id']);
        abort_if($segment === null, 422, 'Segment is not on this booking.');
        $segment->loadMissing('hold.seats');

        $results = [];
        foreach ($data['passengers'] as $entry) {
            $pax = $booking->passengers->firstWhere('id', (int) $entry['id']);
            abort_if($pax === null, 422, 'Passenger is not on this booking.');

            // doc collection at self check-in completes the record
            if (! empty($entry['document_no']) && ($pax->document_no === null || $pax->document_no === '')) {
                $pax->forceFill(['document_no' => $entry['document_no']])->save();
            }

            $pc = $this->checkins->checkIn(
                $segment, $pax,
                isset($entry['flight_seat_id']) ? (int) $entry['flight_seat_id'] : null,
                null, (int) ($entry['baggage_count'] ?? 0), false,
            );
            $results[] = [
                'booking_passenger_id' => $pax->id,
                'status' => $pc->status->value,
                'seat' => $pc->seat?->seatNumber(),
                'pass_no' => $pc->pass?->pass_no,
                'bcbp' => $pc->pass?->bcbp,
                'qr' => $pc->pass === null ? null : $this->qr($pc->pass->bcbp),
            ];
        }

        return response()->json(['data' => ['checked' => $results]], 201);
    }

    /** Seat grid for the self-service picker on a segment. */
    public function checkinGrid(string $pnr, Request $request): JsonResponse
    {
        $booking = $this->resolve($pnr, $request);
        $segment = $booking->segments->firstWhere('id', $request->integer('segment'));
        abort_if($segment === null, 422, 'Segment is not on this booking.');
        $segment->loadMissing('hold.seats');
        $flight = $segment->flight;
        abort_if($flight === null, 500, 'Segment lost its flight.');

        return response()->json(['data' => $this->checkins->grid($flight, $segment)]);
    }

    /** Boarding-pass PDF (token-gated, same contract as documents). */
    public function checkinPass(string $pnr, Request $request): Response
    {
        $booking = $this->resolve($pnr, $request);
        $pc = PaxCheckin::query()
            ->whereIn('booking_segment_id', $booking->segments->pluck('id'))
            ->where('booking_passenger_id', $request->integer('passenger'))
            ->with(['pass', 'passenger.booking', 'segment.flight.route.origin', 'segment.flight.route.destination', 'seat', 'segment.bookingClass'])
            ->firstOrFail();
        $pass = $pc->pass;
        if ($pass === null || $pass->voided_at !== null) {
            abort(404, 'No live boarding pass.');
        }
        $segment = $pc->segment;
        $flight = $segment?->flight;
        if ($segment === null || $flight === null) {
            abort(500, 'Check-in row lost its flight.');
        }
        $seatCabin = $pc->seat?->cabin;

        $writer = new Writer(new ImageRenderer(
            new RendererStyle(140),
            new SvgImageBackEnd,
        ));

        return response(Pdf::loadView('documents.boarding_pass', [
            'pass' => $pass,
            'pax' => $pc->passenger,
            'booking' => $booking,
            'flight' => $flight,
            'seat' => $pc->seat?->seatNumber(),
            'cabin' => $seatCabin->value ?? $segment->bookingClass?->cabin->value ?? 'Y',
            'seq' => str_pad((string) $pc->id, 5, '0', STR_PAD_LEFT),
            'qr' => $writer->writeString($pass->bcbp),
        ])->setPaper('a5', 'landscape')->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="pass-'.$pass->pass_no.'.pdf"',
        ]);
    }

    /** Small inline SVG of the BCBP payload for the mobile pass card. */
    private function qr(string $payload): string
    {
        return (new Writer(new ImageRenderer(
            new RendererStyle(120, 0),
            new SvgImageBackEnd,
        )))->writeString($payload);
    }

    private function disruptionRow(Booking $booking): ?DisruptionBooking
    {
        return DisruptionBooking::query()
            ->where('booking_id', $booking->id)
            ->whereHas('disruption', fn ($q) => $q->where('status', 'open'))
            ->with('disruption.flight.route.origin', 'disruption.flight.route.destination')
            ->latest('id')
            ->first();
    }

    /** pnr + access_token/owner → booking. Same contract as BookingController. */
    private function resolve(string $pnr, Request $request): Booking
    {
        $booking = Booking::query()->withoutGlobalScopes()
            ->where('pnr', strtoupper($pnr))
            ->with($this->loads())
            ->firstOrFail();

        $token = $request->query('token') ?? $request->header('X-Booking-Token');
        abort_unless(
            ($request->user() !== null && $booking->user_id === $request->user()->id)
                || (is_string($token) && hash_equals($booking->access_token, $token)),
            403, 'Booking token required.'
        );

        return $booking;
    }

    /** @return list<string> */
    private function loads(): array
    {
        return [
            'segments.flight.route.origin', 'segments.flight.route.destination',
            'segments.bookingClass', 'segments.hold.seats', 'passengers',
            'ancillaries.ancillary', 'ancillaries.passenger', 'ancillaries.segment',
            'statusEvents',
        ];
    }
}
