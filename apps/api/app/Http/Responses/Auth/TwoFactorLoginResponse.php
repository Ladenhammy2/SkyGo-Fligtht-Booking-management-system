<?php

namespace App\Http\Responses\Auth;

use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse as TwoFactorLoginResponseContract;

class TwoFactorLoginResponse implements TwoFactorLoginResponseContract
{
    public function toResponse($request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'data' => [
                'token_type' => 'Bearer',
                'access_token' => $user->createToken('api')->plainTextToken,
                'user' => (new UserResource($user))->toArray($request),
            ],
            'meta' => ['request_id' => $request->attributes->get('request_id')],
        ]);
    }
}
