<?php

namespace App\Http\Responses\Auth;

use Illuminate\Http\JsonResponse;
use Laravel\Fortify\Contracts\PasswordConfirmedResponse as PasswordConfirmedResponseContract;

class PasswordConfirmedResponse implements PasswordConfirmedResponseContract
{
    public function toResponse($request): JsonResponse
    {
        return response()->json([
            'data' => ['message' => 'Password confirmed.'],
            'meta' => ['request_id' => $request->attributes->get('request_id')],
        ]);
    }
}
