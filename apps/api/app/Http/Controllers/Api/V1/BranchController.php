<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreBranchRequest;
use App\Http\Requests\UpdateBranchRequest;
use App\Http\Resources\BranchResource;
use App\Models\Branch;
use App\Support\Tenancy\TenancyDependents;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BranchController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $branches = Branch::query()
            ->when($request->filled('search'), function ($q) use ($request): void {
                $term = '%'.(string) $request->query('search').'%';
                $q->where(fn ($w) => $w->where('code', 'like', $term)->orWhere('name', 'like', $term));
            })
            ->orderBy('name')
            ->paginate(min((int) $request->query('per_page', 50), 100));

        return BranchResource::collection($branches)->response();
    }

    public function store(StoreBranchRequest $request): JsonResponse
    {
        $branch = Branch::query()->create($request->validated());

        return (new BranchResource($branch))->response()->setStatusCode(201);
    }

    public function update(UpdateBranchRequest $request, Branch $branch): JsonResponse
    {
        $branch->update($request->validated());

        return (new BranchResource($branch->fresh()))->response();
    }

    /**
     * Hard delete — refused while any branch-scoped table still holds
     * rows for the branch (staff, counters, ops records, …).
     */
    public function destroy(Branch $branch): JsonResponse
    {
        $deps = TenancyDependents::forColumn('branch_id', (int) $branch->id, 'branches');
        if ($deps !== []) {
            return response()->json([
                'error' => [
                    'code' => 'has_dependents',
                    'message' => 'Branch has data and cannot be deleted: '.TenancyDependents::describe($deps),
                ],
            ], 422);
        }

        $branch->delete();

        return response()->json(['data' => ['message' => 'Branch deleted.']]);
    }
}
