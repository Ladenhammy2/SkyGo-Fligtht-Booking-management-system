<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Network\Enums\FlightStatus;
use App\Domain\Operations\Enums\DisruptionBookingStatus;
use App\Domain\Operations\Services\DisruptionService;
use App\Domain\Operations\Services\OperationsService;
use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateFlightStatusRequest;
use App\Http\Resources\FlightResource;
use App\Models\Alert;
use App\Models\Disruption;
use App\Models\DisruptionBooking;
use App\Models\Flight;
use App\Support\Tenancy\CompanyContext;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;

/**
 * Operations board + disruption console + ops alerts for staff.
 */
class OpsController extends Controller
{
    public function __construct(
        private readonly OperationsService $ops,
        private readonly DisruptionService $disruptions,
    ) {}

    /**
     * Dense ops board — flights departing within the window with load,
     * readiness flags, and open-disruption markers.
     */
    public function board(Request $request): JsonResponse
    {
        $companyId = app(CompanyContext::class)->companyId();
        $hours = match ($request->query('window', '24h')) {
            '48h' => 48, '7d' => 168, default => 24,
        };
        $from = $request->query('from');
        $to = $request->query('to');
        $start = $from !== null ? Carbon::parse($from)->startOfDay() : now('UTC');
        $end = $to !== null ? Carbon::parse($to)->endOfDay() : now('UTC')->addHours($hours);

        $flights = Flight::query()
            ->with(['route.origin', 'route.destination', 'aircraft', 'aircraftType', 'inventory'])
            ->where('dep_at_utc', '>=', $start)
            ->where('dep_at_utc', '<=', $end)
            ->when($request->filled('search'), fn ($q) => $q->where('flight_number', 'like', '%'.strtoupper((string) $request->query('search')).'%'))
            ->when($request->filled('route_id'), fn ($q) => $q->where('route_id', (int) $request->query('route_id')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->query('status')))
            ->when($request->filled('aircraft_id'), fn ($q) => $q->where('aircraft_id', (int) $request->query('aircraft_id')))
            ->orderBy('dep_at_utc')
            ->limit(300)
            ->get();

        $ids = $flights->pluck('id');
        // pax on confirmed bookings per flight (non-INF count held in pax json)
        $paxByFlight = DB::table('booking_passengers as bp')
            ->join('bookings as b', 'b.id', '=', 'bp.booking_id')
            ->join('booking_segments as bs', 'bs.booking_id', '=', 'b.id')
            ->whereIn('bs.flight_id', $ids)
            ->where('b.status', 'confirmed')
            ->where('bp.type', '!=', 'INF')
            ->selectRaw('bs.flight_id, COUNT(*) as pax')
            ->groupBy('bs.flight_id')->pluck('pax', 'flight_id');
        $ticketsByFlight = DB::table('tickets as t')
            ->join('bookings as b', 'b.id', '=', 't.booking_id')
            ->join('booking_segments as bs', 'bs.booking_id', '=', 'b.id')
            ->whereIn('bs.flight_id', $ids)
            ->where('t.status', 'issued')
            ->selectRaw('bs.flight_id, COUNT(*) as tix')
            ->groupBy('bs.flight_id')->pluck('tix', 'flight_id');
        $disruptions = Disruption::query()->withoutGlobalScopes()
            ->whereIn('flight_id', $ids)->where('status', 'open')
            ->withCount(['bookings as unresolved' => fn ($q) => $q->whereIn('status', DisruptionBookingStatus::resolvable())])
            ->get()->keyBy('flight_id');

        $rows = [];
        foreach ($flights as $f) {
            $sold = (int) $f->inventory->sum('sold');
            $cap = (int) $f->inventory->sum('authorized');
            $pax = (int) ($paxByFlight[$f->id] ?? 0);
            $tix = (int) ($ticketsByFlight[$f->id] ?? 0);
            $d = $disruptions->get($f->id);

            $rows[] = [
                'id' => $f->id,
                'flight_number' => $f->flight_number,
                'route_id' => $f->route_id,
                'origin' => $f->route?->origin?->iata_code,
                'destination' => $f->route?->destination?->iata_code,
                'flight_date' => $f->flight_date->toDateString(),
                'dep_at_utc' => $f->dep_at_utc->toIso8601String(),
                'arr_at_utc' => $f->arr_at_utc->toIso8601String(),
                'est_dep_at_utc' => $f->est_dep_at_utc?->toIso8601String(),
                'est_arr_at_utc' => $f->est_arr_at_utc?->toIso8601String(),
                'status' => $f->status->value,
                'aircraft' => $f->aircraft?->registration,
                'aircraft_type' => $f->aircraftType?->name,
                'dep_terminal' => $f->dep_terminal,
                'dep_gate' => $f->dep_gate,
                'sold' => $sold,
                'pax' => $pax,
                'capacity' => $cap,
                'load_factor' => $cap > 0 ? round($sold / $cap * 100, 1) : null,
                'readiness' => [
                    'aircraft' => $f->aircraft_id !== null,
                    'checkin_open' => in_array($f->status, [FlightStatus::Scheduled, FlightStatus::Delayed, FlightStatus::Boarding], true)
                        && $f->dep_at_utc->diffInHours(now('UTC'), false) <= 24,
                    'boarding' => $f->status === FlightStatus::Boarding,
                    'ticketed' => $pax === 0 || $tix >= $pax,
                ],
                'disruption' => $d !== null ? [
                    'id' => $d->id, 'kind' => $d->kind->value, 'unresolved' => (int) $d->getAttribute('unresolved'),
                ] : null,
            ];
        }

        return response()->json([
            'data' => $rows,
            'meta' => ['window' => ['from' => $start->toIso8601String(), 'to' => $end->toIso8601String()], 'company_id' => $companyId],
        ]);
    }

    /**
     * Status transition + optional delay minutes — the disruption
     * trigger lives in OperationsService.
     */
    public function setStatus(UpdateFlightStatusRequest $request, Flight $flight): JsonResponse
    {
        $to = FlightStatus::from($request->validated('status'));
        $delay = $request->validated('delay_minutes') !== null
            ? (int) $request->validated('delay_minutes') : null;
        [$flight, $disruption] = $this->ops->setStatus(
            $flight, $to, $request->validated('reason'), $delay, $request->user(),
        );

        $flight->load(['statusEvents.user', 'route.origin', 'route.destination', 'aircraftType', 'aircraft']);
        $payload = (new FlightResource($flight))->response()->getData(true);
        if ($disruption !== null) {
            $payload['meta']['disruption'] = ['id' => $disruption->id, 'kind' => $disruption->kind->value];
        }

        return response()->json($payload);
    }

    /** Open disruptions w/ resolution counts. */
    public function disruptions(Request $request): JsonResponse
    {
        $rows = Disruption::query()
            ->with(['flight.route.origin', 'flight.route.destination', 'creator:id,name'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->query('status')))
            ->when($request->filled('kind'), fn ($q) => $q->where('kind', $request->query('kind')))
            ->when(! $request->filled('status'), fn ($q) => $q->where('status', 'open'))
            ->withCount([
                'bookings as total_bookings',
                'bookings as unresolved' => fn ($q) => $q->whereIn('status', DisruptionBookingStatus::resolvable()),
            ])
            ->orderByDesc('created_at')
            ->paginate(min((int) $request->query('per_page', 25), 100));

        $rows->setCollection($rows->getCollection()->map(fn (Disruption $d) => [
            'id' => $d->id,
            'flight_id' => $d->flight_id,
            'flight_number' => $d->flight?->flight_number,
            'route' => $d->flight?->route !== null
                ? $d->flight->route->origin?->iata_code.'→'.$d->flight->route->destination?->iata_code
                : null,
            'flight_date' => $d->flight?->flight_date?->toDateString(),
            'flight_status' => $d->flight?->status->value,
            'kind' => $d->kind->value,
            'reason' => $d->reason,
            'delay_minutes' => $d->delay_minutes,
            'status' => $d->status,
            'total_bookings' => (int) $d->getAttribute('total_bookings'),
            'unresolved' => (int) $d->getAttribute('unresolved'),
            'created_by' => $d->creator?->name,
            'created_at' => $d->created_at?->toIso8601String(),
        ]));

        return JsonResource::collection($rows)->response();
    }

    /** Case detail — affected bookings w/ per-row status + contact. */
    public function disruption(Disruption $disruption): JsonResponse
    {
        $disruption->load(['flight.route.origin', 'flight.route.destination']);
        $rows = $disruption->bookings()
            ->with(['booking:id,pnr,contact_email,contact_phone,status,pax,total_minor,currency_code'])
            ->orderBy('id')->get()
            ->map(fn (DisruptionBooking $r) => [
                'id' => $r->id,
                'booking_id' => $r->booking_id,
                'pnr' => $r->booking?->pnr,
                'contact' => $r->booking?->contact_email,
                'phone' => $r->booking?->contact_phone,
                'booking_status' => $r->booking?->status->value ?? null,
                'pax' => $r->booking?->pax,
                'total_minor' => $r->booking?->total_minor,
                'currency_code' => $r->booking?->currency_code,
                'status' => $r->status->value,
                'notified_at' => $r->notified_at?->toIso8601String(),
                'resolved_at' => $r->resolved_at?->toIso8601String(),
                'resolution' => $r->resolution,
            ]);

        return response()->json([
            'data' => [
                'id' => $disruption->id,
                'kind' => $disruption->kind->value,
                'reason' => $disruption->reason,
                'delay_minutes' => $disruption->delay_minutes,
                'status' => $disruption->status,
                'flight' => $disruption->flight,
                'bookings' => $rows,
            ],
        ]);
    }

    /** Re-notify any pending rows (idempotent). */
    public function notify(Disruption $disruption): JsonResponse
    {
        $sent = $this->disruptions->notifyPending($disruption);

        return response()->json(['data' => ['notified' => $sent]]);
    }

    /** Staff-side rebook for a non-responder. */
    public function rebook(Request $request, Disruption $disruption, int $row): JsonResponse
    {
        $request->validate(['flight_id' => ['required', 'integer']]);
        $r = $disruption->bookings()->findOrFail($row);
        $booking = $this->disruptions->rebook($r, (int) $request->input('flight_id'), $request->user());

        return response()->json(['data' => ['pnr' => $booking->pnr, 'status' => 'rebooked']]);
    }

    /** Staff-side refund/voucher for a non-responder. */
    public function refund(Request $request, Disruption $disruption, int $row): JsonResponse
    {
        $request->validate(['method' => ['nullable', 'in:provider,voucher']]);
        $r = $disruption->bookings()->findOrFail($row);
        [$booking, $refund] = $this->disruptions->refund(
            $r, (string) $request->input('method', 'provider'), $request->user(),
        );

        return response()->json(['data' => [
            'pnr' => $booking->pnr, 'status' => 'refunded',
            'refund' => $refund !== null ? [
                'id' => $refund->id, 'reference' => $refund->reference, 'amount_minor' => $refund->amount_minor,
            ] : null,
        ]]);
    }

    /** Rebook options for one row (staff preview before resolving). */
    public function options(Disruption $disruption, int $row): JsonResponse
    {
        $r = $disruption->bookings()->findOrFail($row);

        return response()->json(['data' => $this->disruptions->options($r)]);
    }

    /** Ops alerts feed. */
    public function alerts(Request $request): JsonResponse
    {
        $rows = Alert::query()
            ->with('acker:id,name')
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->query('status')))
            ->when($request->filled('kind'), fn ($q) => $q->where('kind', $request->query('kind')))
            ->orderByDesc('created_at')
            ->paginate(min((int) $request->query('per_page', 50), 100));

        $rows->setCollection($rows->getCollection()->map(fn (Alert $a) => [
            'id' => $a->id,
            'kind' => $a->kind,
            'severity' => $a->severity,
            'detail' => $a->detail,
            'status' => $a->status,
            'acked_by' => $a->acker?->name,
            'acked_at' => $a->acked_at?->toIso8601String(),
            'created_at' => $a->created_at?->toIso8601String(),
        ]));

        return JsonResource::collection($rows)->response();
    }

    /** Acknowledge an alert — first claim wins. */
    public function ack(Request $request, Alert $alert): JsonResponse
    {
        $flipped = DB::table('alerts')->where('id', $alert->id)->where('status', 'open')
            ->update([
                'status' => 'acked',
                'acked_by' => $request->user()?->id,
                'acked_at' => now('UTC'),
            ]);

        return response()->json(['data' => ['status' => $flipped === 1 ? 'acked' : $alert->fresh()?->status]]);
    }
}
