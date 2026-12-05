<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\Admin\Concerns\StagesPricingWrites;
use App\Http\Controllers\Controller;
use App\Http\Requests\AncillaryRequest;
use App\Http\Resources\AncillaryResource;
use App\Models\Ancillary;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AncillaryController extends Controller
{
    use StagesPricingWrites;

    public function index(Request $request): JsonResponse
    {
        $rows = Ancillary::query()
            ->with('prices')

            ->orderBy('id')
            ->paginate((int) $request->input('per_page', 50));

        return AncillaryResource::collection($rows)->response();
    }

    public function show(Ancillary $ancillary): JsonResponse
    {
        return (new AncillaryResource($ancillary->load('prices')))->response();
    }

    public function store(AncillaryRequest $request): JsonResponse
    {
        return $this->stage('ancillary', 'upsert', $request->validated());
    }

    public function update(AncillaryRequest $request, Ancillary $ancillary): JsonResponse
    {
        return $this->stage('ancillary', 'upsert', $request->validated(), $ancillary);
    }

    public function destroy(Ancillary $ancillary): JsonResponse
    {
        return $this->stage('ancillary', 'delete', [], $ancillary);
    }
}
