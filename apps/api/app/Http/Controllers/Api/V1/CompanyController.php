<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCompanyRequest;
use App\Http\Resources\CompanyResource;
use App\Models\Company;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CompanyController extends Controller
{
    public function index(): JsonResponse
    {
        $companies = Company::query()
            ->withCount('branches')
            ->orderBy('name')
            ->paginate(25);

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
}
