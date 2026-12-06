<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Feature;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `feature:name` — 404s the surface when the flag is off (a disabled
 * feature looks absent, not erroring).
 */
final class RequireFeature
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next, string $flag): Response
    {
        abort_unless(Feature::enabled($flag), 404);

        return $next($request);
    }
}
