<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Every request gets an X-Request-Id: honoured if the caller supplies a sane
 * one, otherwise generated. Shared with logs and returned in the response so
 * support can correlate a user report to a log line.
 */
class AssignRequestId
{
    private const HEADER = 'X-Request-Id';

    public function handle(Request $request, Closure $next): Response
    {
        $id = $request->headers->get(self::HEADER);
        if (! is_string($id) || strlen($id) > 64 || preg_match('/^[\w\-:.]+$/', $id) !== 1) {
            $id = (string) Str::ulid();
        }

        $request->attributes->set('request_id', $id);
        Log::shareContext(['request_id' => $id]);

        $response = $next($request);
        $response->headers->set(self::HEADER, $id);

        return $response;
    }
}
