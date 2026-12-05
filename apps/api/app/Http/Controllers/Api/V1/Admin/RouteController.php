<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreRouteRequest;
use App\Http\Requests\UpdateRouteRequest;
use App\Http\Resources\RouteResource;
use App\Models\Route;
use App\Support\Tenancy\CompanyContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RouteController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $routes = Route::query()
            ->with(['origin', 'destination', 'airline'])
            ->withCount('schedules')
            ->when($request->filled('search'), function ($q) use ($request): void {
                $term = '%'.(string) $request->query('search').'%';
                $q->whereHas('origin', fn ($a) => $a->where('iata_code', 'like', $term)->orWhere('name', 'like', $term))
                    ->orWhereHas('destination', fn ($a) => $a->where('iata_code', 'like', $term)->orWhere('name', 'like', $term));
            })
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->query('status')))
            ->when($request->filled('origin_airport_id'), fn ($q) => $q->where('origin_airport_id', $request->query('origin_airport_id')))
            ->when($request->filled('destination_airport_id'), fn ($q) => $q->where('destination_airport_id', $request->query('destination_airport_id')))
            ->orderBy('id')
            ->paginate(min((int) $request->query('per_page', 25), 100));

        return RouteResource::collection($routes)->response();
    }

    public function store(StoreRouteRequest $request): JsonResponse
    {
        if (app(CompanyContext::class)->companyId() === null) {
            return response()->json([
                'error' => ['code' => 'SELECT_COMPANY', 'message' => 'Select a company (X-Company-Id) to create routes.'],
            ], 422);
        }
        $route = Route::query()->create($request->validated());
        $route->load(['origin', 'destination']);

        return (new RouteResource($route))->response()->setStatusCode(201);
    }

    public function show(Route $route): JsonResponse
    {
        $route->load(['origin', 'destination', 'airline'])->loadCount('schedules');

        return (new RouteResource($route))->response();
    }

    public function update(UpdateRouteRequest $request, Route $route): JsonResponse
    {
        $route->update($request->validated());
        $route->load(['origin', 'destination']);

        return (new RouteResource($route))->response();
    }

    public function destroy(Route $route): JsonResponse
    {
        if ($route->flights()->exists()) {
            return response()->json([
                'error' => ['code' => 'ROUTE_HAS_FLIGHTS', 'message' => 'Route has flights and cannot be deleted.'],
            ], 422);
        }
        $route->schedules()->delete();
        $route->delete();

        return response()->json(['data' => ['deleted' => true]]);
    }
}
