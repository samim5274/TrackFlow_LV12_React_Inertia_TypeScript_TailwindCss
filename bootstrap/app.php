<?php

use App\Http\Middleware\AuthenticateTrackingApi;
use App\Http\Middleware\EnsureDashboardAccess;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\LimitPayloadSize;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [SecurityHeaders::class, HandleInertiaRequests::class]);
        $middleware->alias([
            'dashboard' => EnsureDashboardAccess::class,
            'tracking.auth' => AuthenticateTrackingApi::class,
            'payload.limit' => LimitPayloadSize::class,
        ]);
        // Blocked visitors must not learn which records exist.
        $middleware->prependToPriorityList(SubstituteBindings::class, EnsureDashboardAccess::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*') || $request->expectsJson());
        $exceptions->dontFlash(['credentials', 'access_key', 'test_event_code']);
        $exceptions->respond(function (Response $response, Throwable $e, Request $request) {
            if ($response->getStatusCode() === 419 && ! $request->is('api/*')) {
                Inertia::flash('toast', ['type' => 'error', 'message' => 'The page expired. Please try again.']);

                return back();
            }

            return $response;
        });
    })->create();
