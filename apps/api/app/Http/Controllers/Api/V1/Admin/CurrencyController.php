<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCurrencyRequest;
use App\Http\Requests\UpdateCurrencyRequest;
use App\Http\Resources\CurrencyResource;
use App\Models\Currency;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CurrencyController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $currencies = Currency::query()
            ->when($request->filled('search'), function ($q) use ($request): void {
                $term = '%'.(string) $request->query('search').'%';
                $q->where('name', 'like', $term)->orWhere('code', 'like', $term);
            })
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->query('status')))
            ->orderBy('code')
            ->paginate(min((int) $request->query('per_page', 25), 100));

        return CurrencyResource::collection($currencies)->response();
    }

    public function store(StoreCurrencyRequest $request): JsonResponse
    {
        $data = $request->validated();
        $data['code'] = strtoupper($data['code']);

        return (new CurrencyResource(Currency::query()->create($data)))->response()->setStatusCode(201);
    }

    public function show(Currency $currency): JsonResponse
    {
        return (new CurrencyResource($currency))->response();
    }

    public function update(UpdateCurrencyRequest $request, Currency $currency): JsonResponse
    {
        $currency->update($request->validated());

        return (new CurrencyResource($currency))->response();
    }

    public function destroy(Currency $currency): JsonResponse
    {
        $currency->delete();

        return response()->json(['data' => null], 200);
    }
}
