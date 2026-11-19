<?php

namespace App\Http\Controllers\Workspaces;

use App\Domain\Realtime\Contracts\TerminatesRealtimeConnections;
use App\Http\Controllers\Controller;
use App\Models\Workspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class WorkspaceController extends Controller
{
    /**
     * Update the workspace name.
     */
    public function update(Request $request, Workspace $workspace): RedirectResponse
    {
        Gate::authorize('update', $workspace);

        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
                function ($attribute, $value, $fail) use ($request, $workspace) {
                    $exists = Workspace::where('name', $value)
                        ->where('owner_user_id', $request->user()->id)
                        ->where('id', '!=', $workspace->id)
                        ->exists();
                    if ($exists) {
                        $fail('You already have a workspace with this name.');
                    }
                },
            ],
        ]);

        $workspace->update([
            'name' => $validated['name'],
        ]);

        return redirect()->back()->with('success', 'Workspace updated successfully.');
    }

    /**
     * Delete the workspace.
     */
    public function destroy(Request $request, Workspace $workspace, TerminatesRealtimeConnections $realtimeConnections): RedirectResponse
    {
        Gate::authorize('delete', $workspace);

        $user = $request->user();
        $workspaceCount = $user->workspaceMemberships()->count();
        if ($workspaceCount <= 1) {
            return redirect()->back()->with('error', 'You must keep at least one workspace.');
        }

        $activeWorkspaceId = $request->session()->get('active_workspace_id');
        $formerMembers = DB::transaction(function () use ($workspace) {
            $members = $workspace->members()->with('user')->get();

            $workspace->members()->delete();
            $workspace->delete();

            return $members;
        });

        $formerMembers
            ->pluck('user')
            ->filter()
            ->unique('id')
            ->each(fn ($formerMember) => $realtimeConnections->terminate($formerMember));

        // If the active workspace was deleted, set the active workspace to the user's next oldest workspace
        if ($activeWorkspaceId === $workspace->public_id || $activeWorkspaceId === $workspace->id) {
            $nextWorkspace = $user->workspaceMemberships()
                ->where('workspace_id', '!=', $workspace->id)
                ->oldest('workspace_members.id')
                ->first();

            if ($nextWorkspace) {
                $request->session()->put('active_workspace_id', $nextWorkspace->workspace_id);
            } else {
                $request->session()->forget('active_workspace_id');
            }
        }

        return redirect()->back()->with('success', 'Workspace deleted successfully.');
    }
}
