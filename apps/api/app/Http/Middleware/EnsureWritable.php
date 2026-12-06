<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Feature;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * FEATURE_READ_ONLY write-freeze for zero-downtime deploys: every mutating
 * verb 503s except auth flows (staff must keep signing in) and provider
 * webhooks (upstream retries must not be rejected). Reads pass through.
 */
final class EnsureWritable
{
    /** @var list<string> */
    private const EXEMPT_PREFIXES = [
        'api/v1/login', 'api/v1/register', 'api/v1/logout',
        'api/v1/webhooks',
        'api/v1/user', // Fortify 2FA/password flows stay usable
    ];

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        if (! Feature::enabled('read_only') || $request->isMethod('GET') || $request->isMethod('HEAD')) {
            return $next($request);
        }

        foreach (self::EXEMPT_PREFIXES as $prefix) {
            if ($request->is($prefix.'*')) {
                return $next($request);
            }
        }

        abort(503, 'The system is briefly read-only for maintenance — retry in a moment.');
    }
}
