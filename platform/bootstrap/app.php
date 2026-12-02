<?php

use App\Http\Controllers\HealthController;
use App\Http\Middleware\EnsureActiveWorkspace;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RestrictTestingRoutes;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Support\Facades\Route;
use Sentry\Laravel\Integration;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        // proxy.php first: its domain-bound routes must match before host-agnostic web routes (ADR-007).
        web: [__DIR__.'/../routes/proxy.php', __DIR__.'/../routes/web.php'],
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
        // Readiness for uptime monitors, outside the web group so a ping creates no session or cookies.
        then: function () {
            Route::get('/health', HealthController::class)->middleware('throttle:60,1')->name('health');
        },
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->web(prepend: [
            RestrictTestingRoutes::class,
        ]);
        $middleware->web(append: [
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            SecurityHeaders::class,
        ]);
        $middleware->validateCsrfTokens(except: [
            '_testing/*',
            // Signed unsubscribe links (RFC 8058 one-click POST from mail clients); the signature is the proof.
            'unsubscribe/c/*',
        ]);
        $middleware->alias([
            'active_workspace' => EnsureActiveWorkspace::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Reports to Sentry only when SENTRY_LARAVEL_DSN is set; does nothing otherwise.
        Integration::handles($exceptions);
        //
    })->create();
