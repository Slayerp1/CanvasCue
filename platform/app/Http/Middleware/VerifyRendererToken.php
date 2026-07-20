<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyRendererToken
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $token = config('services.renderer.token');

        if (! $token) {
            abort(500, 'Renderer token not configured.');
        }

        $providedToken = $request->bearerToken() ?? $request->header('X-Renderer-Token');

        if (! hash_equals($token, (string) $providedToken)) {
            abort(401, 'Unauthorized renderer token.');
        }

        return $next($request);
    }
}
