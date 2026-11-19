<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\Workspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AccountController extends Controller
{
    /**
     * Show the account settings page.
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
        $invitations = [];
        $invitationsCount = 0;
        $assetDownloadsEnabled = true;

        if ($workspace) {
            $members = $workspace->members->map(fn ($m) => [
                'id' => $m->user->public_id,
                'name' => $m->user->name,
                'email' => $m->user->email,
                'role' => $m->role,
                'avatar' => $m->user->avatar,
            ])->toArray();

            $invitations = $workspace->invitations()
                ->whereNull('revoked_at')
                ->where('expires_at', '>', now())
                ->get()
                ->map(fn ($i) => [
                    'id' => $i->public_id,
                    'email' => $i->email,
                    'role' => $i->role,
                ])->toArray();

            $invitationsCount = count($invitations);

            // Asset downloads setting stored in Workspace settings array
            $settings = $workspace->settings ?? [];
            $assetDownloadsEnabled = filter_var($settings['asset_downloads_enabled'] ?? true, FILTER_VALIDATE_BOOLEAN);
        }

        return Inertia::render('settings/account', [
            'assetDownloadsEnabled' => $assetDownloadsEnabled,
            'members' => $members,
            'invitationsCount' => $invitationsCount,
            'invitations' => $invitations,
        ]);
    }

    /**
     * Update workspace settings (e.g. Asset downloads toggle).
     */
    public function updateSettings(Request $request): RedirectResponse
    {
        $activeWorkspaceId = $request->session()->get('active_workspace_id');
        $membership = $request->user()?->workspaceMemberships()
            ->where('workspace_id', $activeWorkspaceId)
            ->first();

        if (! $membership) {
            $membership = $request->user()?->workspaceMemberships()
                ->oldest('workspace_members.id')
                ->first();
        }

        $workspace = $membership?->workspace;

        if ($workspace) {
            abort_unless($request->user()->canManageWorkspace($workspace), 403);

            $validated = $request->validate([
                'asset_downloads_enabled' => ['required', 'boolean'],
            ]);

            $settings = $workspace->settings ?? [];
            $settings['asset_downloads_enabled'] = $validated['asset_downloads_enabled'];

            $workspace->update([
                'settings' => $settings,
            ]);
        }

        return redirect()->back();
    }
}
