<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCityRequest;
use App\Http\Requests\UpdateCityRequest;
use App\Http\Resources\CityResource;
use App\Models\City;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CityController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $cities = City::query()
            ->with('country')
            ->when($request->filled('search'), fn ($q) => $q->where('name', 'like', '%'.(string) $request->query('search').'%'))
            ->when($request->filled('country_id'), fn ($q) => $q->where('country_id', (int) $request->query('country_id')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->query('status')))
            ->orderBy('name')
            ->paginate(min((int) $request->query('per_page', 25), 100));

        return CityResource::collection($cities)->response();
    }

    public function store(StoreCityRequest $request): JsonResponse
    {
        $city = City::query()->create($request->validated());
        $city->load('country');

        return (new CityResource($city))->response()->setStatusCode(201);
    }

    public function show(City $city): JsonResponse
    {
        $city->load('country');

        return (new CityResource($city))->response();
    }

    public function update(UpdateCityRequest $request, City $city): JsonResponse
    {
        $city->update($request->validated());
        $city->load('country');

        return (new CityResource($city))->response();
    }

    public function destroy(City $city): JsonResponse
    {
        $city->delete();

        return response()->json(['data' => null], 200);
    }
}
