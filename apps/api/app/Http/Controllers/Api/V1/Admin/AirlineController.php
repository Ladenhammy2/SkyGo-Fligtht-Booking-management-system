<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreAirlineRequest;
use App\Http\Requests\UpdateAirlineRequest;
use App\Http\Resources\AirlineResource;
use App\Models\Airline;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AirlineController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $airlines = Airline::query()
            ->with('logo')
            ->when($request->filled('search'), function ($q) use ($request): void {
                $term = '%'.(string) $request->query('search').'%';
                $q->where('name', 'like', $term)
                    ->orWhere('iata_code', 'like', $term)
                    ->orWhere('icao_code', 'like', $term);
            })
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->query('status')))
            ->orderBy('name')
            ->paginate(min((int) $request->query('per_page', 25), 100));

        return AirlineResource::collection($airlines)->response();
    }

    public function store(StoreAirlineRequest $request): JsonResponse
    {
        $data = $request->validated();
        $data['iata_code'] = strtoupper($data['iata_code']);
        if (isset($data['icao_code'])) {
            $data['icao_code'] = strtoupper($data['icao_code']);
        }

        return (new AirlineResource(Airline::query()->create($data)))->response()->setStatusCode(201);
    }

    public function show(Airline $airline): JsonResponse
    {
        $airline->load('logo');

        return (new AirlineResource($airline))->response();
    }

    public function update(UpdateAirlineRequest $request, Airline $airline): JsonResponse
    {
        $data = $request->validated();
        if (isset($data['iata_code'])) {
            $data['iata_code'] = strtoupper($data['iata_code']);
        }
        if (isset($data['icao_code'])) {
            $data['icao_code'] = strtoupper($data['icao_code']);
        }
        $airline->update($data);

        return (new AirlineResource($airline->load('logo')))->response();
    }

    public function destroy(Airline $airline): JsonResponse
    {
        $airline->delete();

        return response()->json(['data' => null], 200);
    }
}
