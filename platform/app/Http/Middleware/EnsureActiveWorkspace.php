<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveWorkspace
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();

        if (! $user) {
            return $next($request);
        }

        $activeWorkspaceId = $request->session()->get('active_workspace_id');

        if ($activeWorkspaceId) {
            // Verify they still belong to this workspace
            $hasAccess = $user->workspaceMemberships()->where('workspace_id', $activeWorkspaceId)->exists();
            if (! $hasAccess) {
                $activeWorkspaceId = null;
            }
        }

        if (! $activeWorkspaceId) {
            // Auto-select the first workspace they belong to
            $firstWorkspace = $user->workspaceMemberships()->first();

            if ($firstWorkspace) {
                $activeWorkspaceId = $firstWorkspace->workspace_id;
                $request->session()->put('active_workspace_id', $activeWorkspaceId);
            } else {
                // If the user has no workspaces, redirect to onboarding unless already there
                if (! $request->isMethod('GET')) {
                    abort(403, 'No active workspace.');
                }

                if (! $request->routeIs('workspaces.onboarding')) {
                    return redirect()->route('workspaces.onboarding');
                }
            }
        }

        return $next($request);
    }
}
