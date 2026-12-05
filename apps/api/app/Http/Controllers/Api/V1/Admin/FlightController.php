<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Network\Enums\FlightStatus;
use App\Domain\Network\Services\ConflictDetector;
use App\Domain\Network\Services\FlightPublisher;
use App\Domain\Network\Services\FlightTimeCalculator;
use App\Domain\Network\Services\ScheduleService;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreFlightRequest;
use App\Http\Requests\UpdateFlightRequest;
use App\Http\Requests\UpdateFlightStatusRequest;
use App\Http\Resources\FlightResource;
use App\Http\Resources\FlightSeatResource;
use App\Models\Flight;
use App\Models\FlightStatusEvent;
use App\Models\Route;
use App\Models\Schedule;
use App\Support\Tenancy\CompanyContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class FlightController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $flights = Flight::query()
            ->with(['route.origin', 'route.destination', 'aircraftType', 'aircraft'])
            ->when($request->filled('search'), function ($q) use ($request): void {
                $term = '%'.(string) $request->query('search').'%';
                $q->where('flight_number', 'like', $term);
            })
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->query('status')))
            ->when($request->filled('date'), fn ($q) => $q->whereDate('flight_date', $request->query('date')))
            ->when($request->filled('from'), fn ($q) => $q->whereDate('flight_date', '>=', $request->query('from')))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('flight_date', '<=', $request->query('to')))
            ->when($request->filled('route_id'), fn ($q) => $q->where('route_id', $request->query('route_id')))
            ->when($request->filled('aircraft_id'), fn ($q) => $q->where('aircraft_id', $request->query('aircraft_id')))
            ->orderBy('dep_at_utc')
            ->paginate(min((int) $request->query('per_page', 25), 100));

        return FlightResource::collection($flights)->response();
    }

    /**
     * Ad-hoc manual flight (no schedule) — times resolved via airport tz.
     */
    public function store(StoreFlightRequest $request, FlightTimeCalculator $times): JsonResponse
    {
        if (app(CompanyContext::class)->companyId() === null) {
            return response()->json([
                'error' => ['code' => 'SELECT_COMPANY', 'message' => 'Select a company (X-Company-Id) to create flights.'],
            ], 422);
        }

        $data = $request->validated();
        $route = Route::query()->findOrFail($data['route_id']);
        $route->load(['origin', 'destination']);

        // Reuse the schedule-time math through a throwaway schedule shape.
        $stub = new Schedule([
            'dep_time_local' => $data['dep_time_local'],
            'arr_time_local' => $data['arr_time_local'],
            'arr_day_offset' => (int) ($data['arr_day_offset'] ?? 0),
        ]);
        $stub->setRelation('route', $route);
        $resolved = $times->resolve($stub, $data['flight_date']);

        $flight = Flight::query()->create([
            ...$data,
            'flight_number' => strtoupper($data['flight_number']),
            'dep_at_utc' => $resolved['dep_at_utc'],
            'arr_at_utc' => $resolved['arr_at_utc'],
            'status' => FlightStatus::Scheduled,
            'is_manual' => true,
            'created_by' => $request->user()?->id,
        ]);
        $flight->load(['route.origin', 'route.destination', 'aircraftType', 'aircraft']);

        return (new FlightResource($flight))->response()->setStatusCode(201);
    }

    public function show(Flight $flight): JsonResponse
    {
        $flight->load([
            'route.origin', 'route.destination', 'schedule',
            'aircraftType', 'aircraft', 'inventory', 'statusEvents.user',
        ]);

        return (new FlightResource($flight))->response();
    }

    /**
     * Editable fields (aircraft assign/swap, terminals, times, notes).
     * Marks the flight as manually edited — generation never clobbers it.
     */
    public function update(UpdateFlightRequest $request, Flight $flight): JsonResponse
    {
        if ($flight->isPublished()) {
            // Aircraft swaps on published flights need maker-checker when
            // bookings exist — Phase 8/12. For now reject.
            return response()->json([
                'error' => ['code' => 'FLIGHT_PUBLISHED', 'message' => 'Published flights are locked — use Phase 12 disruption flows to change them.'],
            ], 422);
        }

        $data = $request->validated();
        $data['is_manual'] = true;
        $flight->update($data);
        $flight->load(['route.origin', 'route.destination', 'aircraftType', 'aircraft']);

        $conflicts = app(ConflictDetector::class)->check($flight);

        $response = (new FlightResource($flight))->response();
        $payload = $response->getData(true);
        $payload['meta']['conflicts'] = $conflicts;

        return response()->json($payload);
    }

    /**
     * Status transition with history — audited via flight_status_events.
     */
    public function updateStatus(UpdateFlightStatusRequest $request, Flight $flight): JsonResponse
    {
        $to = FlightStatus::from($request->validated('status'));
        $from = $flight->status;

        if (! in_array($to, $from->transitions(), true)) {
            throw ValidationException::withMessages([
                'status' => ["Cannot transition {$from->value} → {$to->value}."],
            ]);
        }

        // Atomic transition — a concurrent status change loses its claim
        // instead of silently overwriting (plus a phantom history row).
        $flipped = $flight->newQuery()
            ->whereKey($flight->getKey())
            ->where('status', $from->value)
            ->update(['status' => $to->value]);

        if ($flipped === 0) {
            throw ValidationException::withMessages([
                'status' => ['Flight status changed concurrently — refresh and retry.'],
            ]);
        }
        $flight->refresh();
        FlightStatusEvent::query()->create([
            'flight_id' => $flight->id,
            'from_status' => $from->value,
            'to_status' => $to->value,
            'reason' => $request->validated('reason'),
            'user_id' => $request->user()?->id,
        ]);

        $flight->load(['statusEvents.user', 'route.origin', 'route.destination', 'aircraftType', 'aircraft']);

        return (new FlightResource($flight))->response();
    }

    /**
     * Pre-publish conflict report — non-destructive.
     */
    public function conflicts(Flight $flight): JsonResponse
    {
        return response()->json([
            'data' => [
                'conflicts' => app(ConflictDetector::class)->check($flight),
                'errors' => app(ConflictDetector::class)->hasErrors(
                    app(ConflictDetector::class)->check($flight),
                ),
            ],
        ]);
    }

    /**
     * Publish: conflict check → snapshot seat map → flight_seats +
     * flight_inventory rows + published_at stamp.
     */
    public function publish(Flight $flight, FlightPublisher $publisher, Request $request): JsonResponse
    {
        $warnings = $publisher->publish($flight, $request->user()?->id);
        $flight->load(['route.origin', 'route.destination', 'aircraftType', 'aircraft', 'inventory', 'statusEvents.user']);

        $response = (new FlightResource($flight))->response();
        $payload = $response->getData(true);
        $payload['meta']['warnings'] = $warnings;

        return response()->json($payload);
    }

    /**
     * Flight seat map — the snapshot used by ops and (Phase 7) customers.
     */
    public function seats(Flight $flight): JsonResponse
    {
        $flight->load('seats');

        return FlightSeatResource::collection($flight->seats)->response();
    }

    /**
     * Horizon generation for the whole company.
     */
    public function generateAll(ScheduleService $service, Request $request): JsonResponse
    {
        $companyId = app(CompanyContext::class)->companyId();
        if ($companyId === null) {
            return response()->json([
                'error' => ['code' => 'SELECT_COMPANY', 'message' => 'Select a company (X-Company-Id) to generate flights.'],
            ], 422);
        }
        $horizon = min((int) $request->input('horizon_days', ScheduleService::DEFAULT_HORIZON_DAYS), 400);

        return response()->json(['data' => $service->generateAll($companyId, $horizon)]);
    }
}
