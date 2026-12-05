<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreDestinationRequest;
use App\Http\Requests\UpdateDestinationRequest;
use App\Http\Resources\DestinationResource;
use App\Models\Destination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DestinationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $destinations = Destination::query()
            ->with(['airport', 'city', 'hero'])
            ->when($request->filled('search'), function ($q) use ($request): void {
                $term = '%'.(string) $request->query('search').'%';
                $q->where('name', 'like', $term)->orWhere('slug', 'like', $term);
            })
            ->when($request->filled('published'), fn ($q) => $q->where('published', $request->boolean('published')))
            ->orderBy('featured_order')
            ->orderBy('name')
            ->paginate(min((int) $request->query('per_page', 25), 100));

        return DestinationResource::collection($destinations)->response();
    }

    public function store(StoreDestinationRequest $request): JsonResponse
    {
        $destination = Destination::query()->create($request->validated());
        $destination->load(['airport', 'city', 'hero']);

        return (new DestinationResource($destination))->response()->setStatusCode(201);
    }

    public function show(Destination $destination): JsonResponse
    {
        $destination->load(['airport', 'city', 'hero']);

        return (new DestinationResource($destination))->response();
    }

    public function update(UpdateDestinationRequest $request, Destination $destination): JsonResponse
    {
        $destination->update($request->validated());
        $destination->load(['airport', 'city', 'hero']);

        return (new DestinationResource($destination))->response();
    }

    public function destroy(Destination $destination): JsonResponse
    {
        $destination->delete();

        return response()->json(['data' => null], 200);
    }
}
