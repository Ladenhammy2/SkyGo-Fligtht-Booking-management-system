<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Pricing\Services\SearchService;
use App\Http\Controllers\Controller;
use App\Http\Requests\SearchRequest;
use Illuminate\Http\JsonResponse;

/**
 * Public search: one-way/return direct flights with per-family offers.
 * Short-TTL cached inside the service; sold-out/unpublished/departed
 * flights are hidden.
 */
class SearchController extends Controller
{
    public function __invoke(SearchRequest $request, SearchService $search): JsonResponse
    {
        $data = $request->validated();
        $paxInput = $data['pax'] ?? [];

        $result = $search->search(
            strtoupper($data['origin']),
            strtoupper($data['destination']),
            $data['date'],
            $data['return_date'] ?? null,
            [
                'ADT' => (int) ($paxInput['ADT'] ?? 1),
                'CHD' => (int) ($paxInput['CHD'] ?? 0),
                'INF' => (int) ($paxInput['INF'] ?? 0),
            ],
            $data['cabin'] ?? null,
        );

        return response()->json([
            'data' => $result,
            'meta' => [
                'query' => [
                    'origin' => strtoupper($data['origin']),
                    'destination' => strtoupper($data['destination']),
                    'date' => $data['date'],
                    'return_date' => $data['return_date'] ?? null,
                ],
                'count' => [
                    'outbound' => count($result['outbound']),
                    'inbound' => $result['inbound'] === null ? null : count($result['inbound']),
                ],
            ],
        ]);
    }
}
