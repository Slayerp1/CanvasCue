<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Models\Workspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class WorkspaceSwitchController extends Controller
{
    /**
     * Switch the active workspace for the authenticated user.
     */
    public function __invoke(Request $request, Workspace $workspace): RedirectResponse
    {
        $user = Auth::user();

        // Verify active membership server-side
        if (! $user->belongsToWorkspace($workspace)) {
            abort(403, 'You are not a member of this workspace.');
        }

        // Store the active workspace ID in the session
        $request->session()->put('active_workspace_id', $workspace->id);

        return redirect()->route('dashboard');
    }
}
