<?php

namespace App\Http\Controllers\Workspaces;

use App\Domain\Activity\Actions\RecordActivity;
use App\Http\Controllers\Controller;
use App\Models\WorkspaceInvitation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AcceptWorkspaceInvitationController extends Controller
{
    /**
     * Accept a workspace invitation.
     */
    public function __invoke(Request $request, WorkspaceInvitation $invitation): RedirectResponse
    {
        // First check if the token matches (using hash comparison)
        $token = $request->query('token');
        if (! $token || hash('sha256', $token) !== $invitation->token_hash) {
            abort(403, 'Invalid invitation token.');
        }

        if (! $invitation->isPending()) {
            abort(403, 'This invitation is expired or has been revoked.');
        }

        $user = $request->user();

        // If the user is unauthenticated, save invitation to session and redirect to register
        if (! $user) {
            $request->session()->put('pending_workspace_invitation', [
                'id' => $invitation->public_id,
                'token' => $token,
                'email' => $invitation->email,
            ]);

            return redirect()->route('register', ['email' => $invitation->email]);
        }

        // Ensure the authenticated user's email matches the invitation
        if ($user->email !== $invitation->email) {
            abort(403, 'This invitation is for a different email address.');
        }

        DB::transaction(function () use ($invitation, $user, $request) {
            // Mark invitation as accepted
            $invitation->update(['accepted_at' => now()]);

            // Add user to workspace
            $invitation->workspace->members()->firstOrCreate(
                ['user_id' => $user->id],
                [
                    'role' => $invitation->role,
                    'joined_at' => now(),
                ]
            );

            app(RecordActivity::class)->handle(
                $invitation->workspace_id,
                $user,
                $invitation,
                'workspace_member_joined',
                ['role' => $invitation->role],
            );

            // Switch active workspace to this new one
            $request->session()->put('active_workspace_id', $invitation->workspace_id);
        });

        return redirect()->route('dashboard')->with('success', "You've successfully joined {$invitation->workspace->name}.");
    }
}
