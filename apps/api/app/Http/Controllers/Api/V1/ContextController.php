<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\BranchResource;
use App\Http\Resources\CompanyResource;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Support\Tenancy\CompanyContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * The top-bar switcher contract. The client stores the selection and sends
 * X-Company-Id / X-Branch-Id on every request — these endpoints only supply
 * the option lists and validate a choice before it is persisted client-side.
 */
class ContextController extends Controller
{
    /** Companies + branches this user may select. */
    public function options(Request $request, CompanyContext $context): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $companies = $user->isSuperAdmin()
            ? Company::query()->where('status', 'active')->orderBy('name')->get()
            : Company::query()->whereKey($user->company_id)->get();

        $branches = $context->companyId() !== null
            ? Branch::query()
                ->withoutGlobalScope('company')
                ->where('company_id', $context->companyId())
                ->where('status', 'active')
                ->orderBy('name')
                ->get()
            : collect();

        return response()->json([
            'data' => [
                'companies' => CompanyResource::collection($companies)->toArray($request),
                'branches' => BranchResource::collection($branches)->toArray($request),
                'current' => [
                    'company_id' => $context->companyId(),
                    'branch_id' => $context->branchId(),
                ],
            ],
            'meta' => ['request_id' => $request->attributes->get('request_id')],
        ]);
    }

    /** Validate a switcher selection; the SPA then sends it as headers. */
    public function switch(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'company_id' => ['nullable', 'integer'],
            'branch_id' => ['nullable', 'integer'],
        ]);

        $companyId = $validated['company_id'] ?? null;
        $branchId = $validated['branch_id'] ?? null;

        if (! $user->isStaff()) {
            throw ValidationException::withMessages([
                'company_id' => ['Only staff can switch company context.'],
            ]);
        }

        if ($companyId !== null
            && ! $user->isSuperAdmin()
            && $user->company_id !== $companyId) {
            throw ValidationException::withMessages([
                'company_id' => ['You do not belong to this company.'],
            ]);
        }

        if ($companyId !== null
            && ! Company::query()->whereKey($companyId)->where('status', 'active')->exists()) {
            throw ValidationException::withMessages([
                'company_id' => ['Unknown or inactive company.'],
            ]);
        }

        if ($branchId !== null) {
            $branch = Branch::query()->withoutGlobalScope('company')
                ->whereKey($branchId)->where('status', 'active')->first();

            if ($branch === null || ($companyId !== null && $branch->company_id !== $companyId)) {
                throw ValidationException::withMessages([
                    'branch_id' => ['Branch does not belong to the selected company.'],
                ]);
            }

            if (! $user->isSuperAdmin() && $branch->company_id !== $user->company_id) {
                throw ValidationException::withMessages([
                    'branch_id' => ['You do not belong to this branch.'],
                ]);
            }
        }

        return response()->json([
            'data' => ['company_id' => $companyId, 'branch_id' => $branchId],
            'meta' => ['request_id' => $request->attributes->get('request_id')],
        ]);
    }
}
