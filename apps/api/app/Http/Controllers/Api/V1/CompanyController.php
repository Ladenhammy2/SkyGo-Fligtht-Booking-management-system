<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCompanyRequest;
use App\Http\Resources\CompanyResource;
use App\Models\Company;
use App\Support\Tenancy\TenancyDependents;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CompanyController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $companies = Company::query()
            ->withCount('branches')
            ->when($request->filled('search'), function ($q) use ($request): void {
                $term = '%'.(string) $request->query('search').'%';
                $q->where(fn ($w) => $w->where('code', 'like', $term)->orWhere('name', 'like', $term));
            })
            ->orderBy('name')
            ->paginate(min((int) $request->query('per_page', 25), 100));

        return CompanyResource::collection($companies)->response();
    }

    public function store(StoreCompanyRequest $request): JsonResponse
    {
        $company = Company::query()->create($request->validated());

        return (new CompanyResource($company))->response()->setStatusCode(201);
    }

    public function show(Company $company): JsonResponse
    {
        $company->loadCount('branches');

        return (new CompanyResource($company))->response();
    }

    public function update(Request $request, Company $company): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['sometimes', 'string', 'max:20', 'unique:companies,code,'.$company->id],
            'name' => ['sometimes', 'string', 'max:255'],
            'status' => ['sometimes', 'in:active,suspended'],
        ]);

        $company->update($validated);

        return (new CompanyResource($company))->response();
    }

    /**
     * Hard delete — refused while any company-scoped table still holds
     * rows for the tenant (branches, users, master data, settings, …).
     */
    public function destroy(Company $company): JsonResponse
    {
        $deps = TenancyDependents::forColumn('company_id', (int) $company->id, 'companies');
        if ($deps !== []) {
            return response()->json([
                'error' => [
                    'code' => 'has_dependents',
                    'message' => 'Company has data and cannot be deleted: '.TenancyDependents::describe($deps),
                ],
            ], 422);
        }

        $company->delete();

        return response()->json(['data' => ['message' => 'Company deleted.']]);
    }
}
