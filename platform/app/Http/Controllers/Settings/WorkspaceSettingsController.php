<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class WorkspaceSettingsController extends Controller
{
    /**
     * Show the workspace settings page.
     */
    public function edit(Request $request): Response
    {
        $activeWorkspaceId = $request->session()->get('active_workspace_id');
        $membership = $request->user()?->workspaceMemberships()
            ->with(['workspace.members.user', 'workspace.invitations'])
            ->where('workspace_id', $activeWorkspaceId)
            ->first();

        // Fallback to first workspace if session active_workspace_id is not set
        if (! $membership) {
            $membership = $request->user()?->workspaceMemberships()
                ->with(['workspace.members.user', 'workspace.invitations'])
                ->oldest('workspace_members.id')
                ->first();
        }

        $workspace = $membership?->workspace;
        $members = [];
        $invitationsCount = 0;

        if ($workspace) {
            $members = $workspace->members->map(fn ($m) => [
                'id' => $m->user->public_id,
                'name' => $m->user->name,
                'email' => $m->user->email,
                'role' => $m->role,
                'avatar' => $m->user->avatar,
            ])->toArray();

            $invitationsCount = $workspace->invitations()->count();
        }

        return Inertia::render('settings/workspace', [
            'workspaceName' => $workspace?->name ?? 'Your Workspace',
            'members' => $members,
            'invitationsCount' => $invitationsCount,
            'planCode' => $workspace?->plan_code ?? 'free',
        ]);
    }
}
