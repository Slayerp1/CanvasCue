<?php

namespace App\Domain\Workspaces\Actions;

use App\Models\User;
use App\Models\WorkspaceInvitation;
use Illuminate\Http\Request;

/** After sign-up, accept the invitation the visitor arrived with (if it matches their email). */
class AcceptPendingWorkspaceInvitation
{
    public function handle(Request $request, User $user): void
    {
        $pending = $request->session()->get('pending_workspace_invitation');
        if (! $pending) {
            return;
        }

        $invitation = WorkspaceInvitation::where('public_id', $pending['id'])->first();

        if ($invitation &&
            $invitation->isPending() &&
            $invitation->email === $user->email &&
            hash('sha256', $pending['token']) === $invitation->token_hash
        ) {
            $invitation->update(['accepted_at' => now()]);

            $invitation->workspace->members()->firstOrCreate(
                ['user_id' => $user->id],
                [
                    'role' => $invitation->role,
                    'joined_at' => now(),
                ]
            );

            $invitation->workspace->activities()->create([
                'user_id' => $user->id,
                'action' => 'workspace_member_joined',
                'description' => 'User joined the workspace via invitation after registration.',
            ]);

            // Set this as the active workspace, overriding the personal one just created
            $request->session()->put('active_workspace_id', $invitation->workspace_id);
        }

        $request->session()->forget('pending_workspace_invitation');
    }
}
