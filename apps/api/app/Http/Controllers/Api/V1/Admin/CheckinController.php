<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Checkin\Services\CheckinService;
use App\Domain\Checkin\Services\GateScanService;
use App\Domain\Checkin\Services\ManifestService;
use App\Http\Controllers\Controller;
use App\Models\BookingPassenger;
use App\Models\BookingSegment;
use App\Models\Flight;
use App\Models\FlightCheckin;
use App\Models\PaxCheckin;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * DCS staff surface — desk table, seat assignment, counter checklist,
 * offload/no-show, gate scanning and manifests.
 */
class CheckinController extends Controller
{
    public function __construct(
        private readonly CheckinService $checkins,
        private readonly GateScanService $scans,
        private readonly ManifestService $manifests,
    ) {}

    /** Desk view: session state, pax rows, summary counts. */
    public function desk(Flight $flight): JsonResponse
    {
        $desk = $this->checkins->desk($flight);
        $session = $this->checkins->session($flight);
        [$open, $close] = $this->checkins->window($flight);

        return response()->json(['data' => [
            'session' => $session === null ? null : [
                'id' => $session->id,
                'status' => $session->status->value,
                'opened_at' => $session->opened_at->toIso8601String(),
                'closed_at' => $session->closed_at?->toIso8601String(),
            ],
            'window' => [
                'opens_at' => $open->toIso8601String(),
                'closes_at' => $close->toIso8601String(),
                'open' => $this->checkins->withinWindow($flight),
            ],
            'flight' => [
                'id' => $flight->id,
                'flight_number' => $flight->flight_number,
                'dep_at_utc' => $flight->dep_at_utc->toIso8601String(),
                'origin' => $flight->route?->origin?->iata_code,
                'destination' => $flight->route?->destination?->iata_code,
                'status' => $flight->status->value,
                'gate' => $flight->dep_gate,
                'terminal' => $flight->dep_terminal,
            ],
            'rows' => $desk['rows'],
            'summary' => $desk['summary'],
        ]]);
    }

    /** Seat grid for the assignment panel (states relative to a segment's own hold). */
    public function grid(Flight $flight, Request $request): JsonResponse
    {
        $segment = null;
        if ($request->integer('segment')) {
            $segment = BookingSegment::query()->where('flight_id', $flight->id)
                ->with('hold.seats')->findOrFail($request->integer('segment'));
        }

        return response()->json(['data' => $this->checkins->grid($flight, $segment)]);
    }

    /** Explicit open (desk "Start check-in"); idempotent while open. */
    public function open(Flight $flight): JsonResponse
    {
        abort_unless($this->checkins->withinWindow($flight), 422, 'Outside the check-in window.');

        return response()->json(['data' => $this->checkins->open($flight, request()->user())], 201);
    }

    /** Staff check-in of one passenger. */
    public function checkIn(Flight $flight, Request $request): JsonResponse
    {
        $data = $request->validate([
            'booking_segment_id' => 'required|integer',
            'booking_passenger_id' => 'required|integer',
            'flight_seat_id' => 'nullable|integer',
            'baggage_count' => 'nullable|integer|min:0|max:9',
            'id_verified' => 'nullable|boolean',
        ]);

        $segment = BookingSegment::query()->where('flight_id', $flight->id)
            ->with('hold.seats')->findOrFail((int) $data['booking_segment_id']);
        $pax = BookingPassenger::query()
            ->where('booking_id', $segment->booking_id)
            ->findOrFail((int) $data['booking_passenger_id']);

        $checkin = $this->checkins->checkIn(
            $segment, $pax, $data['flight_seat_id'] ?? null,
            $request->user(), (int) ($data['baggage_count'] ?? 0),
            (bool) ($data['id_verified'] ?? false),
        );

        return response()->json(['data' => $checkin], 201);
    }

    /** Manual seat override — reason audited on the row. */
    public function assignSeat(PaxCheckin $checkin, Request $request): JsonResponse
    {
        $data = $request->validate([
            'flight_seat_id' => 'required|integer',
            'reason' => 'nullable|string|max:200',
        ]);
        $checkin->loadMissing('segment.hold.seats');

        return response()->json(['data' => $this->checkins->assignSeat(
            $checkin, (int) $data['flight_seat_id'], $data['reason'] ?? null, $request->user())]);
    }

    public function checklist(PaxCheckin $checkin, Request $request): JsonResponse
    {
        $data = $request->validate([
            'id_verified' => 'nullable|boolean',
            'bag_added' => 'nullable|boolean',
            'baggage_count' => 'nullable|integer|min:0|max:9',
        ]);

        return response()->json(['data' => $this->checkins->setChecklist($checkin, $data)]);
    }

    public function offload(PaxCheckin $checkin): JsonResponse
    {
        return response()->json(['data' => $this->checkins->offload($checkin)]);
    }

    public function noShow(PaxCheckin $checkin): JsonResponse
    {
        return response()->json(['data' => $this->checkins->offload($checkin, noShow: true)]);
    }

    /** Issue (or reissue) a boarding pass — the "pass issued" checklist step. */
    public function issuePass(PaxCheckin $checkin): JsonResponse
    {
        $checkin->load('pass');

        return response()->json(['data' => $this->checkins->issuePass($checkin)]);
    }

    /** Complete: closes the session, runs reconciliation + export hook. */
    public function complete(FlightCheckin $session): JsonResponse
    {
        return response()->json(['data' => $this->checkins->complete($session, request()->user())]);
    }

    /** Gate scan — live or PWA-replayed (client_event_id dedupes). */
    public function scan(Flight $flight, Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => 'required|string|max:140',
            'gate' => 'nullable|string|max:12',
            'client_event_id' => 'nullable|string|max:64',
        ]);

        return response()->json(['data' => $this->scans->scan(
            $data['code'], $flight, $data['gate'] ?? null,
            $request->user(), $data['client_event_id'] ?? null)]);
    }

    public function scanBatch(Flight $flight, Request $request): JsonResponse
    {
        $data = $request->validate([
            'scans' => 'required|array|min:1|max:200',
            'scans.*.code' => 'required|string|max:140',
            'scans.*.gate' => 'nullable|string|max:12',
            'scans.*.client_event_id' => 'nullable|string|max:64',
        ]);

        return response()->json(['data' => $this->scans->scanBatch($flight, $data['scans'], $request->user())]);
    }

    /** Manifest rows + reconciliation (JSON), or PDF/CSV download. */
    public function manifest(Flight $flight, Request $request): JsonResponse|Response
    {
        $recon = $this->checkins->reconciliation($flight);

        return match ($request->query('format')) {
            'pdf' => response($this->manifests->pdf($flight, $recon), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="manifest-'.$flight->flight_number.'.pdf"',
            ]),
            'csv' => response($this->manifests->csv($flight), 200, [
                'Content-Type' => 'text/csv',
                'Content-Disposition' => 'attachment; filename="manifest-'.$flight->flight_number.'.csv"',
            ]),
            default => response()->json(['data' => [
                'rows' => $this->manifests->rows($flight),
                'reconciliation' => $recon,
            ]]),
        };
    }

    /** Boarding-pass PDF for a checked pax (staff reprint path). */
    public function pass(PaxCheckin $checkin): Response
    {
        $checkin->loadMissing(['pass', 'passenger.booking', 'segment.flight.route.origin', 'segment.flight.route.destination', 'seat', 'segment.bookingClass']);
        $pass = $checkin->pass;
        $segment = $checkin->segment;
        $pax = $checkin->passenger;
        if ($pass === null || $pass->voided_at !== null) {
            abort(404, 'No live boarding pass.');
        }
        if ($segment === null || $pax === null) {
            abort(500, 'Check-in row lost its relations.');
        }
        $flight = $segment->flight;
        if ($flight === null) {
            abort(500, 'Check-in row lost its flight.');
        }

        $writer = new Writer(new ImageRenderer(
            new RendererStyle(140),
            new SvgImageBackEnd,
        ));

        $seatCabin = $checkin->seat?->cabin;
        $cabin = $seatCabin->value ?? $segment->bookingClass?->cabin->value ?? 'Y';

        return response(Pdf::loadView('documents.boarding_pass', [
            'pass' => $pass,
            'pax' => $pax,
            'booking' => $pax->booking,
            'flight' => $flight,
            'seat' => $checkin->seat?->seatNumber(),
            'cabin' => $cabin,
            'seq' => str_pad((string) $checkin->id, 5, '0', STR_PAD_LEFT),
            'qr' => $writer->writeString($pass->bcbp),
        ])->setPaper('a5', 'landscape')->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="pass-'.$pass->pass_no.'.pdf"',
        ]);
    }
}
