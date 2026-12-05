<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\Admin\Concerns\StagesPricingWrites;
use App\Http\Controllers\Controller;
use App\Http\Requests\DiscountRequest;
use App\Http\Resources\DiscountResource;
use App\Models\Discount;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DiscountController extends Controller
{
    use StagesPricingWrites;

    public function index(Request $request): JsonResponse
    {
        $rows = Discount::query()

            ->orderBy('id')
            ->paginate((int) $request->input('per_page', 50));

        return DiscountResource::collection($rows)->response();
    }

    public function show(Discount $discount): JsonResponse
    {
        return (new DiscountResource($discount))->response();
    }

    public function store(DiscountRequest $request): JsonResponse
    {
        return $this->stage('discount', 'upsert', $request->validated());
    }

    public function update(DiscountRequest $request, Discount $discount): JsonResponse
    {
        return $this->stage('discount', 'upsert', $request->validated(), $discount);
    }

    public function destroy(Discount $discount): JsonResponse
    {
        return $this->stage('discount', 'delete', [], $discount);
    }
}
