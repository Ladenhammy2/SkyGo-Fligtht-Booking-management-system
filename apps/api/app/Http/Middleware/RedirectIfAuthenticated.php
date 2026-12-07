<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guest-only routes (Fortify login/register). Token API clients legitimately
 * re-authenticate — the response already carries the JSON token envelope, and
 * the Sanctum stateful session is simply re-established — so skip the web
 * redirect for JSON requests. HTML clients keep the classic home redirect.
 */
class RedirectIfAuthenticated
{
    public function handle(Request $request, Closure $next, string ...$guards): Response
    {
        $guards = empty($guards) ? [null] : $guards;

        foreach ($guards as $guard) {
            if (Auth::guard($guard)->check()) {
                if ($request->expectsJson()) {
                    return $next($request);
                }

                return redirect(config('fortify.home', '/'));
            }
        }

        return $next($request);
    }
}
