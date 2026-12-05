<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCountryRequest;
use App\Http\Requests\UpdateCountryRequest;
use App\Http\Resources\CountryResource;
use App\Models\Country;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CountryController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $countries = Country::query()
            ->when($request->filled('search'), function ($q) use ($request): void {
                $term = '%'.(string) $request->query('search').'%';
                $q->where('name', 'like', $term)->orWhere('iso2', 'like', $term)->orWhere('iso3', 'like', $term);
            })
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->query('status')))
            ->orderBy('name')
            ->paginate(min((int) $request->query('per_page', 25), 100));

        return CountryResource::collection($countries)->response();
    }

    public function store(StoreCountryRequest $request): JsonResponse
    {
        $data = $request->validated();
        $data['iso2'] = strtoupper($data['iso2']);
        $data['iso3'] = strtoupper($data['iso3']);

        return (new CountryResource(Country::query()->create($data)))->response()->setStatusCode(201);
    }

    public function show(Country $country): JsonResponse
    {
        return (new CountryResource($country))->response();
    }

    public function update(UpdateCountryRequest $request, Country $country): JsonResponse
    {
        $country->update($request->validated());

        return (new CountryResource($country))->response();
    }

    public function destroy(Country $country): JsonResponse
    {
        $country->delete();

        return response()->json(['data' => null], 200);
    }
}
