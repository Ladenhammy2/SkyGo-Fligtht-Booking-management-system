<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\DestinationResource;
use App\Models\Destination;
use Illuminate\Http\JsonResponse;

/**
 * Public published destinations for the booking web app — never exposes
 * unpublished content (test-enforced).
 */
class PublicDestinationController extends Controller
{
    public function index(): JsonResponse
    {
        $destinations = Destination::query()
            ->published()
            ->live()
            ->with(['airport', 'city.country', 'hero'])
            ->orderBy('featured_order')
            ->orderBy('name')
            ->limit(50)
            ->get();

        return DestinationResource::collection($destinations)->response();
    }

    public function show(string $slug): JsonResponse
    {
        $destination = Destination::query()
            ->published()
            ->live()
            ->with(['airport', 'city.country', 'hero'])
            ->where('slug', $slug)
            ->firstOrFail();

        return (new DestinationResource($destination))->response();
    }
}
