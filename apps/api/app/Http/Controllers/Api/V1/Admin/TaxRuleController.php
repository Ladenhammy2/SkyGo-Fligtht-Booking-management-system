<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\Admin\Concerns\StagesPricingWrites;
use App\Http\Controllers\Controller;
use App\Http\Requests\TaxRuleRequest;
use App\Http\Resources\TaxRuleResource;
use App\Models\TaxRule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TaxRuleController extends Controller
{
    use StagesPricingWrites;

    public function index(Request $request): JsonResponse
    {
        $rows = TaxRule::query()

            ->orderBy('id')
            ->paginate((int) $request->input('per_page', 50));

        return TaxRuleResource::collection($rows)->response();
    }

    public function show(TaxRule $taxRule): JsonResponse
    {
        return (new TaxRuleResource($taxRule))->response();
    }

    public function store(TaxRuleRequest $request): JsonResponse
    {
        return $this->stage('tax_rule', 'upsert', $request->validated());
    }

    public function update(TaxRuleRequest $request, TaxRule $taxRule): JsonResponse
    {
        return $this->stage('tax_rule', 'upsert', $request->validated(), $taxRule);
    }

    public function destroy(TaxRule $taxRule): JsonResponse
    {
        return $this->stage('tax_rule', 'delete', [], $taxRule);
    }
}
