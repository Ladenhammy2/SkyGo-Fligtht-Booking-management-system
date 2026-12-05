<?php

use App\Http\Middleware\AssignRequestId;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(AssignRequestId::class);
        // Sanctum SPA cookie auth for /api/* (stateful domains via env).
        $middleware->statefulApi();
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Consistent error envelope: { "error": { code, message, details } }.
        $exceptions->renderable(function (Throwable $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            [$status, $code, $message, $details] = match (true) {
                $e instanceof ValidationException => [
                    422, 'validation_failed', 'The given data failed validation.',
                    ['fields' => $e->errors()],
                ],
                $e instanceof AuthenticationException => [
                    401, 'unauthenticated', 'Authentication required.', null,
                ],
                $e instanceof AuthorizationException => [
                    403, 'forbidden', 'You are not allowed to perform this action.', null,
                ],
                $e instanceof ModelNotFoundException, $e instanceof NotFoundHttpException => [
                    404, 'not_found', 'The requested resource was not found.', null,
                ],
                $e instanceof ThrottleRequestsException => [
                    429, 'throttled', 'Too many requests. Slow down and retry.', null,
                ],
                $e instanceof HttpExceptionInterface => [
                    $e->getStatusCode(), 'http_error', $e->getMessage() ?: 'Request failed.', null,
                ],
                default => [
                    500, 'server_error',
                    config('app.debug') ? $e->getMessage() : 'An unexpected error occurred.',
                    config('app.debug') ? ['exception' => $e::class] : null,
                ],
            };

            return response()->json([
                'error' => array_filter([
                    'code' => $code,
                    'message' => $message,
                    'details' => $details,
                ]),
            ], $status);
        });
    })->create();
