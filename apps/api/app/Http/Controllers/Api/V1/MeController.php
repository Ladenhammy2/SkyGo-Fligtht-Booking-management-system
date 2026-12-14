<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\BookingResource;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Support\Tenancy\CompanyContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MeController extends Controller
{
    public function show(Request $request, CompanyContext $context): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'data' => [
                'user' => (new UserResource($user))->toArray($request),
                'context' => [
                    'company_id' => $context->companyId(),
                    'branch_id' => $context->branchId(),
                ],
            ],
            'meta' => ['request_id' => $request->attributes->get('request_id')],
        ]);
    }

    /** "My trips" — the signed-in customer's bookings, newest first. */
    public function bookings(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $bookings = $user->bookings()
            ->with(['segments.flight.route.origin', 'segments.flight.route.destination', 'segments.bookingClass', 'passengers'])
            ->latest('id')->paginate(10);

        return BookingResource::collection($bookings)->response();
    }

    /** Active Sanctum tokens ("sessions") for the current user. */
    public function sessions(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $current = $user->currentAccessToken();

        $tokens = $user->tokens()
            ->orderByDesc('last_used_at')
            ->get()
            ->map(fn ($token) => [
                'id' => $token->id,
                'name' => $token->name,
                'last_used_at' => $token->last_used_at?->toISOString(),
                'created_at' => $token->created_at?->toISOString(),
                'current' => optional($current)->id === $token->id,
            ]);

        return response()->json([
            'data' => $tokens,
            'meta' => ['request_id' => $request->attributes->get('request_id')],
        ]);
    }

    public function revokeSession(Request $request, int $token): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $user->tokens()->whereKey($token)->delete();

        return response()->json([
            'data' => ['message' => 'Session revoked.'],
            'meta' => ['request_id' => $request->attributes->get('request_id')],
        ]);
    }

    public function loginHistory(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $history = $user->loginHistories()
            ->orderByDesc('created_at')
            ->paginate(20);

        return response()->json([
            'data' => $history->items(),
            'meta' => [
                'request_id' => $request->attributes->get('request_id'),
                'pagination' => [
                    'total' => $history->total(),
                    'per_page' => $history->perPage(),
                    'current_page' => $history->currentPage(),
                    'last_page' => $history->lastPage(),
                ],
            ],
        ]);
    }
}
