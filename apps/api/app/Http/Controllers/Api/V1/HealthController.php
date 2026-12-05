<?php

namespace App\Http\Controllers\Api\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Deep health check — reports each dependency, not just "app is up".
 * GET /api/v1/health
 */
class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $checks = [
            'database' => $this->check(fn () => DB::select('select 1')),
            'queue' => $this->check(fn () => DB::table('jobs')->count()),
            'cache' => $this->check(function (): void {
                $key = 'health:'.now()->timestamp;
                Cache::put($key, 'ok', 5);
                if (Cache::get($key) !== 'ok') {
                    throw new \RuntimeException('cache read-back failed');
                }
            }),
            'storage' => $this->check(function (): void {
                $key = 'health-'.now()->timestamp.'.tmp';
                Storage::put($key, 'ok');
                Storage::delete($key);
            }),
        ];

        $ok = ! in_array('fail', $checks, true);

        return response()->json([
            'status' => $ok ? 'ok' : 'degraded',
            'checks' => $checks,
            'version' => config('app.version', 'dev'),
            'time' => now()->toIso8601String(),
        ], $ok ? 200 : 503);
    }

    private function check(callable $probe): string
    {
        try {
            $probe();

            return 'ok';
        } catch (Throwable) {
            return 'fail';
        }
    }
}
