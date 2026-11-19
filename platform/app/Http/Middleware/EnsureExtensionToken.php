<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Settings\BrowserExtensionController;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * The extension API accepts only browser-extension connection tokens (never a session or another token).
 */
class EnsureExtensionToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->user()?->currentAccessToken();

        if (! $token instanceof PersonalAccessToken
            || $token->name !== BrowserExtensionController::TOKEN_NAME
            || ! $token->can(BrowserExtensionController::ABILITY)) {
            return response()->json(['error' => 'extension_token_required', 'message' => 'Connect the extension with a CanvasCue connection code.'], 403);
        }

        return $next($request);
    }
}
