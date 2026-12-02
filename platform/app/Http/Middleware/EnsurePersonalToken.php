<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Settings\IntegrationsController;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * The agent API accepts only personal access tokens (never a session, extension token or other
 * token), and only with the scope the route needs.
 */
class EnsurePersonalToken
{
    public function handle(Request $request, Closure $next, string $scope = IntegrationsController::SCOPE_READ): Response
    {
        $token = $request->user()?->currentAccessToken();

        if (! $token instanceof PersonalAccessToken || ! IntegrationsController::isPersonalToken($token)) {
            return response()->json(['error' => 'personal_token_required', 'message' => 'Use a personal access token from Settings → Integrations.'], 403);
        }

        if (! $token->can($scope)) {
            return response()->json(['error' => 'insufficient_scope', 'message' => "This token is missing the {$scope} permission."], 403);
        }

        return $next($request);
    }
}
