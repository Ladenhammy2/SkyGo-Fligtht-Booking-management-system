<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Network\Services\ScheduleService;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreScheduleRequest;
use App\Http\Requests\UpdateScheduleRequest;
use App\Http\Resources\ScheduleResource;
use App\Models\Schedule;
use App\Support\Tenancy\CompanyContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ScheduleController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $schedules = Schedule::query()
            ->with(['route.origin', 'route.destination', 'aircraftType', 'aircraft'])
            ->withCount('flights')
            ->when($request->filled('search'), function ($q) use ($request): void {
                $term = '%'.(string) $request->query('search').'%';
                $q->where('flight_number', 'like', $term);
            })
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->query('status')))
            ->when($request->filled('route_id'), fn ($q) => $q->where('route_id', $request->query('route_id')))
            ->orderBy('flight_number')
            ->paginate(min((int) $request->query('per_page', 25), 100));

        return ScheduleResource::collection($schedules)->response();
    }

    public function store(StoreScheduleRequest $request): JsonResponse
    {
        if (app(CompanyContext::class)->companyId() === null) {
            return response()->json([
                'error' => ['code' => 'SELECT_COMPANY', 'message' => 'Select a company (X-Company-Id) to create schedules.'],
            ], 422);
        }
        $data = $request->validated();
        $data['flight_number'] = strtoupper($data['flight_number']);
        $data['days_of_week'] = array_values(array_unique(array_map('intval', $data['days_of_week'])));
        sort($data['days_of_week']);
        $schedule = Schedule::query()->create($data);
        $schedule->refresh();
        $schedule->load(['route.origin', 'route.destination', 'aircraftType']);

        return (new ScheduleResource($schedule))->response()->setStatusCode(201);
    }

    public function show(Schedule $schedule): JsonResponse
    {
        $schedule->load(['route.origin', 'route.destination', 'aircraftType', 'aircraft'])->loadCount('flights');

        return (new ScheduleResource($schedule))->response();
    }

    public function update(UpdateScheduleRequest $request, Schedule $schedule): JsonResponse
    {
        $data = $request->validated();
        if (isset($data['flight_number'])) {
            $data['flight_number'] = strtoupper($data['flight_number']);
        }
        if (isset($data['days_of_week'])) {
            $data['days_of_week'] = array_values(array_unique(array_map('intval', $data['days_of_week'])));
            sort($data['days_of_week']);
        }
        $schedule->update($data);
        $schedule->load(['route.origin', 'route.destination', 'aircraftType', 'aircraft']);

        return (new ScheduleResource($schedule))->response();
    }

    public function destroy(Schedule $schedule): JsonResponse
    {
        if ($schedule->flights()->exists()) {
            return response()->json([
                'error' => ['code' => 'SCHEDULE_HAS_FLIGHTS', 'message' => 'Schedule has generated flights — suspend it instead of deleting.'],
            ], 422);
        }
        $schedule->delete();

        return response()->json(['data' => ['deleted' => true]]);
    }

    /**
     * Generate dated flights for this schedule over the horizon window.
     * Idempotent — only fills dates with no existing flight.
     */
    public function generate(Schedule $schedule, ScheduleService $service, Request $request): JsonResponse
    {
        $horizon = min((int) $request->input('horizon_days', ScheduleService::DEFAULT_HORIZON_DAYS), 400);
        $from = $request->date('from');
        $to = $request->date('to');
        $result = $service->generate(
            $schedule,
            horizonDays: $horizon,
            from: $from !== null ? CarbonImmutable::instance($from) : null,
            to: $to !== null ? CarbonImmutable::instance($to) : null,
        );

        return response()->json(['data' => $result]);
    }

    /**
     * Preview a regeneration — what would be created and which generated
     * (non-manual, unpublished) flights would be removed.
     */
    public function previewRegenerate(Schedule $schedule, ScheduleService $service): JsonResponse
    {
        return response()->json(['data' => $service->previewRegenerate($schedule)]);
    }

    /**
     * Apply a regeneration — delete generated unpublished flights no longer
     * served, fill gaps. Manual + published flights are protected.
     */
    public function regenerate(Schedule $schedule, ScheduleService $service): JsonResponse
    {
        return response()->json(['data' => $service->applyRegenerate($schedule)]);
    }
}
