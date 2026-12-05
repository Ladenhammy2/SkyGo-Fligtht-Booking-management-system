<?php

namespace App\Http\Controllers\Api\V1\Admin\Concerns;

use App\Domain\Identity\Services\ApprovalService;
use App\Http\Resources\ApprovalRequestResource;
use App\Support\Tenancy\CompanyContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;

/**
 * Maker-checker writes: mutations stage an ApprovalRequest; the pricing
 * listener executes them once a *different* user approves.
 */
trait StagesPricingWrites
{
    /** @param array<string, mixed> $attributes */
    private function stage(
        string $resource,
        string $verb,
        array $attributes,
        ?Model $subject = null,
    ): JsonResponse {
        $companyId = app(CompanyContext::class)->companyId();
        if ($companyId === null) {
            return response()->json([
                'error' => ['code' => 'SELECT_COMPANY', 'message' => 'Select a company (X-Company-Id) to make pricing changes.'],
            ], 422);
        }
        $payload = [
            'company_id' => $companyId,
            'attributes' => $attributes,
        ];
        if ($subject !== null) {
            $payload['id'] = $subject->getKey();
        }
        $requester = request()->user();
        abort_if($requester === null, 401);
        $request = app(ApprovalService::class)->request(
            "pricing.{$resource}.{$verb}", $payload, $requester, $subject);

        return (new ApprovalRequestResource($request))->response()->setStatusCode(202);
    }
}
