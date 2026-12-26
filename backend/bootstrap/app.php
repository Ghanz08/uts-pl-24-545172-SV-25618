<?php

use App\Http\Controllers\HealthController;
use App\Http\Middleware\AssignRequestContext;
use App\Http\Middleware\ForceJsonResponse;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        // Outside the web/api groups on purpose: no session or auth, so /health
        // still answers 503 (instead of crashing) when the database is down.
        then: fn () => Route::get('/health', HealthController::class),
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(AssignRequestContext::class);
        $middleware->prependToGroup('api', ForceJsonResponse::class);
        // Behind the frontend's Nginx proxy inside the Compose network.
        $middleware->trustProxies(at: '*');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*'));

        // Validation failures are not "reported" by Laravel, so log them here and let the
        // default 422 rendering continue (return null). Only field names, never the values.
        $exceptions->render(function (ValidationException $e, Request $request) {
            if (! $request->is('api/login')) { // the login controller logs its own failures
                Log::warning('request.validation_failed', [
                    'user_id' => Auth::guard('sanctum')->hasUser() ? Auth::guard('sanctum')->id() : null,
                    'action' => $request->route()?->getActionMethod(),
                    'fields' => array_keys($e->errors()),
                ]);
            }

            return null;
        });

        // Replace Laravel's default report for SQL errors: that one contains the query with its
        // bindings (emails, password hashes). Keep the SQLSTATE and driver code instead.
        $exceptions->report(function (QueryException $e) {
            [$sqlState, $driverCode] = [$e->errorInfo[0] ?? (string) $e->getCode(), $e->errorInfo[1] ?? null];
            $connectionLost = str_starts_with((string) $sqlState, '08') || in_array($driverCode, [2002, 2003, 2006, 1045], true)
                || str_contains($e->getMessage(), '[2002]');
            Log::error('db.query_failed', [
                'user_id' => Auth::guard('sanctum')->hasUser() ? Auth::guard('sanctum')->id() : null,
                'connection' => $e->connectionName,
                'reason' => $connectionLost ? 'connection_failed' : 'query_failed',
                'sqlstate' => $sqlState,
                'driver_code' => $driverCode,
            ]);
        })->stop();

        $exceptions->render(fn (ModelNotFoundException|NotFoundHttpException $e, Request $request) => $request->is('api/*')
            ? response()->json(['message' => 'Data tidak ditemukan.'], 404)
            : null);
    })->create();
