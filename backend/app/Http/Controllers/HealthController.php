<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Readiness check used by the Compose healthcheck: 200 only when the database
 * and the cache really answer, 503 (with the failing parts named) otherwise.
 */
class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $results = ['database' => $this->probe(fn () => DB::select('select 1'))];

        // The cache store lives in MySQL too (CACHE_STORE=database): when the database is already
        // down, a second probe would only wait out the same connect timeout again.
        $results['cache'] = $results['database']['reason'] !== null && config('cache.stores.'.config('cache.default').'.driver') === 'database'
            ? ['check' => ['status' => 'down', 'error' => 'depends_on_database', 'latency_ms' => 0], 'reason' => 'cache store "database" uses the unreachable database']
            : $this->probe(function () {
                $key = 'health:'.Str::random(12);
                Cache::put($key, 'ok', 10);
                $ok = Cache::get($key) === 'ok';
                Cache::forget($key);
                if (! $ok) {
                    throw new RuntimeException('cache read-back mismatch');
                }
            });

        $failing = array_keys(array_filter($results, fn ($r) => $r['reason'] !== null));

        if ($failing) {
            // The driver message goes to the log only; the public response just names the failing part.
            Log::error('health.check_failed', [
                'actor' => 'compose-healthcheck',
                'action' => 'GET /health',
                'failing' => $failing,
                'reasons' => array_map(fn ($name) => $results[$name]['reason'], array_combine($failing, $failing)),
            ]);
        }

        return response()->json([
            'status' => $failing ? 'unhealthy' : 'healthy',
            'failing' => $failing,
            'checks' => array_map(fn ($r) => $r['check'], $results),
        ], $failing ? 503 : 200);
    }

    /** @return array{check: array<string, mixed>, reason: ?string} */
    private function probe(callable $check): array
    {
        $start = microtime(true);
        $ms = fn () => round((microtime(true) - $start) * 1000, 1);

        try {
            $check();

            return ['check' => ['status' => 'up', 'latency_ms' => $ms()], 'reason' => null];
        } catch (Throwable $e) {
            return [
                'check' => ['status' => 'down', 'error' => 'unreachable', 'latency_ms' => $ms()],
                'reason' => Str::limit(($e->getPrevious() ?? $e)->getMessage(), 240),
            ];
        }
    }
}
