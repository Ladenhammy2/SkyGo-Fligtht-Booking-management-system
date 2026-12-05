<?php

namespace App\Http\Responses\Auth;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Laravel\Fortify\Contracts\LogoutResponse as LogoutResponseContract;

class LogoutResponse implements LogoutResponseContract
{
    public function toResponse($request): JsonResponse
    {
        // Fortify already logged out the web guard — resolve the bearer
        // token through sanctum to revoke the token the client holds.
        /** @var User|null $user */
        $user = $request->user('sanctum') ?? $request->user();
        $user?->currentAccessToken()?->delete();

        return response()->json([
            'data' => ['message' => 'Logged out.'],
            'meta' => ['request_id' => $request->attributes->get('request_id')],
        ]);
    }
}
