<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Used by Fortify's internal authenticated routes (2FA management, passkeys,
 * profile). Accepts a Sanctum bearer token first, then the web session that
 * the login/2FA-challenge flow establishes.
 */
class AuthenticateViaSanctumOrWeb
{
    /** @param string ...$guards Ignored — this middleware fixes its own order. */
    public function handle(Request $request, Closure $next, string ...$guards): Response
    {
        foreach (['sanctum', 'web'] as $guard) {
            if (Auth::guard($guard)->check()) {
                Auth::shouldUse($guard);

                return $next($request);
            }
        }

        throw new AuthenticationException('Unauthenticated.', ['sanctum', 'web']);
    }
}
