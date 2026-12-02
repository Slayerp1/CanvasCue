<?php

use App\Http\Controllers\Canvases\ReviewProxySiteController;
use Illuminate\Support\Facades\Route;

/*
 * Separate-origin review proxy (ADR-007). Loaded before web.php so these
 * domain-bound routes win over host-agnostic app routes. The whole `web`
 * middleware group (session, cookies, CSRF, Inertia) is excluded on purpose.
 */
$proxyDomain = config('canvascue.proxy.domain');

if (is_string($proxyDomain) && trim($proxyDomain) !== '') {
    Route::withoutMiddleware('web')
        ->domain('{proxyHost}.'.strtolower(trim($proxyDomain)))
        ->middleware('throttle:600,1')
        ->group(function (): void {
            Route::any('{path?}', ReviewProxySiteController::class)
                ->where('path', '.*')
                ->name('review-proxy.site');
        });
}
