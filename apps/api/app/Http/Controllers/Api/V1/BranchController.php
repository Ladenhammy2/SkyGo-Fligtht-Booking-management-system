<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreBranchRequest;
use App\Http\Requests\UpdateBranchRequest;
use App\Http\Resources\BranchResource;
use App\Models\Branch;
use Illuminate\Http\JsonResponse;

class BranchController extends Controller
{
    public function index(): JsonResponse
    {
        $branches = Branch::query()->orderBy('name')->paginate(50);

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

    public function destroy(Branch $branch): JsonResponse
    {
        $branch->update(['status' => 'suspended']);

        return response()->json(['data' => ['message' => 'Branch suspended.']]);
    }
}
