<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * OWASP response hardening. The API serves JSON only, so the CSP is a
 * deny-all net against content sniffing / framing of error payloads.
 * Credentialed responses (bearer / booking token) are never stored by
 * intermediaries — they carry PII (passengers, payments, documents).
 * HSTS is only asserted over TLS (local dev is plain HTTP).
 */
final class SecurityHeaders
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        $response->headers->set('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'");

        if ($request->secure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        $credentialed = $request->bearerToken() !== null
            || $request->header('X-Booking-Token') !== null
            || $request->query('token') !== null
            || $request->user() !== null;
        if ($credentialed) {
            $response->headers->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }
}
