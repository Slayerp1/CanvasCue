<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The /_testing/* routes (automated test fixtures, including one that signs in as any user) exist only
 * when APP_ENV is local or testing. As a second guard, independent of APP_ENV, they also answer only on
 * loopback and development hosts, never on a real domain: a production server mistakenly configured with
 * APP_ENV=local still returns 404 for them (security review 2026-12-02).
 */
class RestrictTestingRoutes
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('_testing', '_testing/*') && ! self::isDevelopmentHost($request->getHost())) {
            abort(404);
        }

        return $next($request);
    }

    public static function isDevelopmentHost(string $host): bool
    {
        $host = strtolower(trim($host, '[]'));

        return in_array($host, ['localhost', '127.0.0.1', '::1'], true)
            || str_ends_with($host, '.localhost')
            || str_ends_with($host, '.test');
    }
}
