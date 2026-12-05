<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\AirportResource;
use App\Models\Airport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * §6 airport autocomplete: prefix + FULLTEXT hybrid, exact-code-first,
 * target <100ms. Public (booking search needs it unauthenticated).
 */
class AirportAutocompleteController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['required', 'string', 'min:1', 'max:60'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:20'],
        ]);

        $term = strtoupper(trim((string) $validated['q']));
        $limit = (int) ($validated['limit'] ?? 8);

        $airports = Airport::query()
            ->with('city')
            ->autocomplete($term, $limit)
            ->get();

        return AirportResource::collection($airports)->response();
    }
}
