<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreAircraftTypeRequest;
use App\Http\Requests\UpdateAircraftTypeRequest;
use App\Http\Resources\AircraftTypeResource;
use App\Models\AircraftType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AircraftTypeController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $types = AircraftType::query()
            ->withCount('aircraft')
            ->when($request->filled('search'), function ($q) use ($request): void {
                $term = '%'.(string) $request->query('search').'%';
                $q->where('name', 'like', $term)
                    ->orWhere('iata_code', 'like', $term)
                    ->orWhere('icao_code', 'like', $term)
                    ->orWhere('manufacturer', 'like', $term);
            })
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->query('status')))
            ->orderBy('manufacturer')->orderBy('name')
            ->paginate(min((int) $request->query('per_page', 25), 100));

        return AircraftTypeResource::collection($types)->response();
    }

    public function store(StoreAircraftTypeRequest $request): JsonResponse
    {
        $data = $request->validated();
        $data['iata_code'] = strtoupper($data['iata_code']);
        if (isset($data['icao_code'])) {
            $data['icao_code'] = strtoupper($data['icao_code']);
        }
        $type = AircraftType::query()->create($data);

        return (new AircraftTypeResource($type))->response()->setStatusCode(201);
    }

    public function show(AircraftType $aircraftType): JsonResponse
    {
        $aircraftType->loadCount('aircraft');

        return (new AircraftTypeResource($aircraftType))->response();
    }

    public function update(UpdateAircraftTypeRequest $request, AircraftType $aircraftType): JsonResponse
    {
        $data = $request->validated();
        if (isset($data['iata_code'])) {
            $data['iata_code'] = strtoupper($data['iata_code']);
        }
        if (isset($data['icao_code'])) {
            $data['icao_code'] = strtoupper($data['icao_code']);
        }
        $aircraftType->update($data);

        return (new AircraftTypeResource($aircraftType))->response();
    }

    public function destroy(AircraftType $aircraftType): JsonResponse
    {
        if ($aircraftType->aircraft()->exists()) {
            return response()->json([
                'error' => [
                    'code' => 'AIRCRAFT_TYPE_IN_USE',
                    'message' => 'Aircraft type is assigned to one or more aircraft.',
                ],
            ], 422);
        }
        $aircraftType->delete();

        return response()->json(['data' => ['deleted' => true]]);
    }
}
