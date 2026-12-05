<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\Admin\Concerns\StagesPricingWrites;
use App\Http\Controllers\Controller;
use App\Http\Requests\PromoCodeRequest;
use App\Http\Resources\PromoCodeResource;
use App\Models\PromoCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PromoCodeController extends Controller
{
    use StagesPricingWrites;

    public function index(Request $request): JsonResponse
    {
        $rows = PromoCode::query()
            ->with('discount')

            ->orderBy('id')
            ->paginate((int) $request->input('per_page', 50));

        return PromoCodeResource::collection($rows)->response();
    }

    public function show(PromoCode $promoCode): JsonResponse
    {
        return (new PromoCodeResource($promoCode->load('discount')))->response();
    }

    public function store(PromoCodeRequest $request): JsonResponse
    {
        return $this->stage('promo_code', 'upsert', $request->validated());
    }

    public function update(PromoCodeRequest $request, PromoCode $promoCode): JsonResponse
    {
        return $this->stage('promo_code', 'upsert', $request->validated(), $promoCode);
    }

    public function destroy(PromoCode $promoCode): JsonResponse
    {
        return $this->stage('promo_code', 'delete', [], $promoCode);
    }
}
