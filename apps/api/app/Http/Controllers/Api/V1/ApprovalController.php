<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Identity\Services\ApprovalService;
use App\Http\Controllers\Controller;
use App\Http\Requests\RejectApprovalRequest;
use App\Http\Resources\ApprovalRequestResource;
use App\Models\ApprovalRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ApprovalController extends Controller
{
    public function __construct(private readonly ApprovalService $approvals) {}

    public function index(Request $request): JsonResponse
    {
        $requests = ApprovalRequest::query()
            ->with(['requester:id,name,email', 'approver:id,name,email'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', (string) $request->string('status')))
            ->when($request->filled('action'), fn ($q) => $q->where('action', (string) $request->string('action')))
            ->orderByDesc('created_at')
            ->paginate((int) $request->integer('per_page', 25));

        return ApprovalRequestResource::collection($requests)->response();
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'action' => ['required', 'string', 'max:80', Rule::notIn(['approval.requested', 'approval.approved'])],
            'subject_type' => ['nullable', 'string', 'max:255'],
            'subject_id' => ['nullable', 'string', 'max:64'],
            'payload' => ['required', 'array'],
        ]);

        /** @var User $user */
        $user = $request->user();

        $approval = $this->approvals->request(
            $validated['action'],
            $validated['payload'],
            $user
        );

        return (new ApprovalRequestResource($approval))->response()->setStatusCode(201);
    }

    public function approve(Request $request, ApprovalRequest $approval): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return (new ApprovalRequestResource(
            $this->approvals->approve($approval, $user)
        ))->response();
    }

    public function reject(RejectApprovalRequest $request, ApprovalRequest $approval): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return (new ApprovalRequestResource(
            $this->approvals->reject($approval, $user, $request->validated('reason'))
        ))->response();
    }

    public function cancel(Request $request, ApprovalRequest $approval): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return (new ApprovalRequestResource(
            $this->approvals->cancel($approval, $user)
        ))->response();
    }
}
