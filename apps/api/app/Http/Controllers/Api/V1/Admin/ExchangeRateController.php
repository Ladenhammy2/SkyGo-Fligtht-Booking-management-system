<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreExchangeRateRequest;
use App\Http\Requests\UpdateExchangeRateRequest;
use App\Http\Resources\ExchangeRateResource;
use App\Models\ExchangeRate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ExchangeRateController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $rates = ExchangeRate::query()
            ->when($request->filled('base_code'), fn ($q) => $q->where('base_code', strtoupper((string) $request->query('base_code'))))
            ->when($request->filled('quote_code'), fn ($q) => $q->where('quote_code', strtoupper((string) $request->query('quote_code'))))
            ->orderByDesc('effective_from')
            ->paginate(min((int) $request->query('per_page', 25), 100));

        return ExchangeRateResource::collection($rates)->response();
    }

    public function store(StoreExchangeRateRequest $request): JsonResponse
    {
        $data = $request->validated();
        $data['base_code'] = strtoupper($data['base_code']);
        $data['quote_code'] = strtoupper($data['quote_code']);

        return (new ExchangeRateResource(ExchangeRate::query()->create($data)))->response()->setStatusCode(201);
    }

    public function show(ExchangeRate $exchangeRate): JsonResponse
    {
        return (new ExchangeRateResource($exchangeRate))->response();
    }

    public function update(UpdateExchangeRateRequest $request, ExchangeRate $exchangeRate): JsonResponse
    {
        $exchangeRate->update($request->validated());

        return (new ExchangeRateResource($exchangeRate))->response();
    }

    public function destroy(ExchangeRate $exchangeRate): JsonResponse
    {
        $exchangeRate->delete();

        return response()->json(['data' => null], 200);
    }
}
