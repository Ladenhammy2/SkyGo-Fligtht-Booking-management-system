<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Ancillaries\Services\AncillaryService;
use App\Http\Controllers\Api\V1\Admin\Concerns\StagesPricingWrites;
use App\Http\Controllers\Controller;
use App\Http\Requests\AncillaryRequest;
use App\Http\Resources\AncillaryResource;
use App\Models\Ancillary;
use App\Support\Tenancy\CompanyContext;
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

    /** Sold/refunded/voided EMD revenue per product — ?from=&to=&branch_id= */
    public function revenue(Request $request, AncillaryService $service, CompanyContext $context): JsonResponse
    {
        $data = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'branch_id' => ['nullable', 'integer'],
        ]);
        $companyId = $context->companyId();
        abort_if($companyId === null, 422, 'Select a company (X-Company-Id).');

        return response()->json($service->revenue(
            $companyId,
            isset($data['branch_id']) ? (int) $data['branch_id'] : null,
            $data['from'] ?? null,
            $data['to'] ?? null,
        ));
    }
}
