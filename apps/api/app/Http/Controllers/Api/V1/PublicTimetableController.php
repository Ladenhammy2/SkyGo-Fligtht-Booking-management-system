<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Flight;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Public timetable — published flights only, local times at each end.
 * Phase 7's web app consumes this; it is intentionally read-only data.
 */
class PublicTimetableController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $request->validate([
            'origin' => ['sometimes', 'string', 'size:3'],
            'destination' => ['sometimes', 'string', 'size:3'],
            'flight_number' => ['sometimes', 'string', 'max:8'],
            'from' => ['sometimes', 'date'],
            'to' => ['sometimes', 'date', 'after_or_equal:from'],
        ]);

        $flights = Flight::query()
            ->with(['route.origin', 'route.destination', 'aircraftType', 'statusEvents' => fn ($q) => $q->limit(8)])
            ->whereNotNull('published_at')
            ->when($request->filled('flight_number'), fn ($q) => $q->where('flight_number', strtoupper((string) $request->query('flight_number'))))
            ->when($request->filled('origin'), function ($q) use ($request): void {
                $q->whereHas('route.origin', fn ($a) => $a->where('iata_code', strtoupper((string) $request->query('origin'))));
            })
            ->when($request->filled('destination'), function ($q) use ($request): void {
                $q->whereHas('route.destination', fn ($a) => $a->where('iata_code', strtoupper((string) $request->query('destination'))));
            })
            ->when($request->filled('from'), fn ($q) => $q->whereDate('dep_at_utc', '>=', $request->query('from')))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('dep_at_utc', '<=', $request->query('to')))
            ->orderBy('dep_at_utc')
            ->paginate(min((int) $request->query('per_page', 25), 100));

        return response()->json([
            'data' => $flights->map(fn (Flight $f) => [
                'id' => $f->id,
                'route_id' => $f->route_id,
                'flight_number' => $f->flight_number,
                'status' => $f->status->value,
                'origin' => $f->route?->origin?->iata_code,
                'origin_city' => $f->route?->origin?->municipality,
                'destination' => $f->route?->destination?->iata_code,
                'destination_city' => $f->route?->destination?->municipality,
                'duration_minutes' => (int) $f->dep_at_utc->diffInMinutes($f->arr_at_utc),
                'dep_local' => $f->dep_at_utc->copy()->setTimezone(
                    new \DateTimeZone($f->route?->origin->timezone ?? 'UTC'),
                )->format('Y-m-d H:i'),
                'arr_local' => $f->arr_at_utc->copy()->setTimezone(
                    new \DateTimeZone($f->route?->destination->timezone ?? 'UTC'),
                )->format('Y-m-d H:i'),
                'dep_at_utc' => $f->dep_at_utc->toISOString(),
                'arr_at_utc' => $f->arr_at_utc->toISOString(),
                'est_dep_local' => $f->est_dep_at_utc?->copy()->setTimezone(
                    new \DateTimeZone($f->route?->origin->timezone ?? 'UTC'),
                )->format('Y-m-d H:i'),
                'est_arr_local' => $f->est_arr_at_utc?->copy()->setTimezone(
                    new \DateTimeZone($f->route?->destination->timezone ?? 'UTC'),
                )->format('Y-m-d H:i'),
                'dep_terminal' => $f->dep_terminal,
                'dep_gate' => $f->dep_gate,
                'arr_terminal' => $f->arr_terminal,
                'arr_gate' => $f->arr_gate,
                'aircraft_type' => $f->aircraftType?->iata_code,
                'status_reason' => $f->statusEvents->first()?->reason,
                'events' => $f->statusEvents->map(fn ($e) => [
                    'from' => $e->from_status,
                    'to' => $e->to_status,
                    'reason' => $e->reason,
                    'at_local' => $e->created_at->copy()->setTimezone(
                        new \DateTimeZone($f->route?->origin->timezone ?? 'UTC'),
                    )->format('Y-m-d H:i'),
                ])->all(),
            ])->all(),
            'meta' => [
                'current_page' => $flights->currentPage(),
                'last_page' => $flights->lastPage(),
                'per_page' => $flights->perPage(),
                'total' => $flights->total(),
            ],
        ]);
    }
}
