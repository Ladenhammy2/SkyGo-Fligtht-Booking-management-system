<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreAirportRequest;
use App\Http\Requests\UpdateAirportRequest;
use App\Http\Resources\AirportResource;
use App\Models\Airport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AirportController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $airports = Airport::query()
            ->with('city')
            ->when($request->filled('search'), function ($q) use ($request): void {
                $term = '%'.(string) $request->query('search').'%';
                $q->where('name', 'like', $term)
                    ->orWhere('iata_code', 'like', $term)
                    ->orWhere('icao_code', 'like', $term)
                    ->orWhere('municipality', 'like', $term);
            })
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->query('status')))
            ->orderBy('iata_code')
            ->paginate(min((int) $request->query('per_page', 25), 100));

        return AirportResource::collection($airports)->response();
    }

    public function store(StoreAirportRequest $request): JsonResponse
    {
        $data = $request->validated();
        $data['iata_code'] = strtoupper($data['iata_code']);
        if (isset($data['icao_code'])) {
            $data['icao_code'] = strtoupper($data['icao_code']);
        }
        $airport = Airport::query()->create($data);
        $airport->load('city');

        return (new AirportResource($airport))->response()->setStatusCode(201);
    }

    public function show(Airport $airport): JsonResponse
    {
        $airport->load('city.country');

        return (new AirportResource($airport))->response();
    }

    public function update(UpdateAirportRequest $request, Airport $airport): JsonResponse
    {
        $data = $request->validated();
        if (isset($data['iata_code'])) {
            $data['iata_code'] = strtoupper($data['iata_code']);
        }
        if (isset($data['icao_code'])) {
            $data['icao_code'] = strtoupper($data['icao_code']);
        }
        $airport->update($data);
        $airport->load('city');

        return (new AirportResource($airport))->response();
    }

    public function destroy(Airport $airport): JsonResponse
    {
        $airport->delete();

        return response()->json(['data' => null], 200);
    }
}
