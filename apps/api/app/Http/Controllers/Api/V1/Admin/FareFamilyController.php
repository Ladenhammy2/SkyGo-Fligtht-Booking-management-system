<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\Admin\Concerns\StagesPricingWrites;
use App\Http\Controllers\Controller;
use App\Http\Requests\FareFamilyRequest;
use App\Http\Resources\FareFamilyResource;
use App\Models\FareFamily;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FareFamilyController extends Controller
{
    use StagesPricingWrites;

    public function index(Request $request): JsonResponse
    {
        $rows = FareFamily::query()
            ->with('bookingClass')
            ->when($request->filled('cabin'), fn ($q) => $q->where('cabin', $request->query('cabin')))
            ->orderBy('sort_order')->orderBy('id')
            ->paginate((int) $request->input('per_page', 50));

        return FareFamilyResource::collection($rows)->response();
    }

    public function show(FareFamily $fareFamily): JsonResponse
    {
        return (new FareFamilyResource($fareFamily->load('bookingClass')))->response();
    }

    public function store(FareFamilyRequest $request): JsonResponse
    {
        return $this->stage('fare_family', 'upsert', $request->validated());
    }

    public function update(FareFamilyRequest $request, FareFamily $fareFamily): JsonResponse
    {
        return $this->stage('fare_family', 'upsert', $request->validated(), $fareFamily);
    }

    public function destroy(FareFamily $fareFamily): JsonResponse
    {
        return $this->stage('fare_family', 'delete', [], $fareFamily);
    }
}
