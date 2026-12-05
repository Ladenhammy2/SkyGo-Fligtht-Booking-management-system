<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\Admin\Concerns\StagesPricingWrites;
use App\Http\Controllers\Controller;
use App\Http\Requests\FareBulkRequest;
use App\Http\Requests\FareRequest;
use App\Http\Resources\FareResource;
use App\Models\Fare;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FareController extends Controller
{
    use StagesPricingWrites;

    public function index(Request $request): JsonResponse
    {
        $rows = Fare::query()
            ->with(['fareFamily', 'route.origin', 'route.destination'])
            ->when($request->filled('route_id'), fn ($q) => $q->where('route_id', (int) $request->query('route_id')))
            ->when($request->filled('fare_family_id'), fn ($q) => $q->where('fare_family_id', (int) $request->query('fare_family_id')))
            ->when($request->filled('pax_type'), fn ($q) => $q->where('pax_type', $request->query('pax_type')))
            ->orderBy('route_id')->orderBy('fare_family_id')->orderBy('pax_type')
            ->paginate((int) $request->input('per_page', 50));

        return FareResource::collection($rows)->response();
    }

    public function show(Fare $fare): JsonResponse
    {
        return (new FareResource($fare->load(['fareFamily', 'route'])))->response();
    }

    public function store(FareRequest $request): JsonResponse
    {
        return $this->stage('fare', 'upsert', $request->validated());
    }

    /** Calendar bulk editor — one approval applies one fare row per route. */
    public function bulk(FareBulkRequest $request): JsonResponse
    {
        $d = $request->validated();
        $routeIds = is_array($d['route_ids'] ?? null) ? $d['route_ids'] : [];
        $rows = array_map(fn (int $routeId): array => [
            'route_id' => $routeId,
            'fare_family_id' => $d['fare_family_id'],
            'booking_class_id' => $d['booking_class_id'],
            'pax_type' => $d['pax_type'],
            'trip_type' => $d['trip_type'],
            'currency_code' => $d['currency_code'],
            'amount_minor' => $d['amount_minor'],
            'travel_from' => $d['travel_from'],
            'travel_to' => $d['travel_to'],
            'status' => 'active',
        ], $routeIds);

        return $this->stage('fare', 'bulk-upsert', ['rows' => $rows]);
    }

    public function update(FareRequest $request, Fare $fare): JsonResponse
    {
        return $this->stage('fare', 'upsert', $request->validated(), $fare);
    }

    public function destroy(Fare $fare): JsonResponse
    {
        return $this->stage('fare', 'delete', [], $fare);
    }
}
