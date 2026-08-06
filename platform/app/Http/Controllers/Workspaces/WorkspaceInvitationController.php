<?php

namespace App\Http\Controllers\Workspaces;

use App\Domain\Activity\Actions\RecordActivity;
use App\Http\Controllers\Controller;
use App\Mail\WorkspaceInvitationMail;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

class WorkspaceInvitationController extends Controller
{
    /**
     * Store a newly created invitation in storage.
     */
    public function store(Request $request, Workspace $workspace, RecordActivity $recordActivity): RedirectResponse
    {
        Gate::authorize('manage', [WorkspaceInvitation::class, $workspace]);

        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'role' => ['required', 'string', 'in:member,admin'],
        ]);

        // Check if user is already a member
        $existingMember = $workspace->members()->whereHas('user', function ($q) use ($validated) {
            $q->where('email', $validated['email']);
        })->exists();

        if ($existingMember) {
            return back()->withErrors(['email' => 'User is already a member of this workspace.']);
        }

        // Generate token
        $token = Str::random(40);
        $tokenHash = hash('sha256', $token);

        // The schema allows only one invitation record per workspace/email.
        // Reuse an existing record so resending/reinviting cannot violate the
        // unique constraint after a previous invitation was revoked.
        $invitation = $workspace->invitations()->firstOrNew([
            'email' => $validated['email'],
        ]);
        $invitation->fill([
            'email' => $validated['email'],
            'role' => $validated['role'],
            'token_hash' => $tokenHash,
            'invited_by_user_id' => $request->user()->id,
            'expires_at' => now()->addDays(7),
            'revoked_at' => null,
        ]);
        $invitation->save();

        $acceptUrl = URL::signedRoute('workspaces.invitations.accept', [
            'invitation' => $invitation->public_id,
            'token' => $token,
        ]);

        Mail::to($validated['email'])->send(new WorkspaceInvitationMail($invitation, $acceptUrl));

        $recordActivity->handle(
            $workspace->id,
            $request->user(),
            $invitation,
            'workspace.invitation_sent',
            ['invited_email' => $invitation->email, 'role' => $invitation->role]
        );

        return back()->with('success', 'Invitation sent successfully.');
    }

    /**
     * Revoke the specified invitation.
     */
    public function destroy(Request $request, Workspace $workspace, WorkspaceInvitation $invitation, RecordActivity $recordActivity): RedirectResponse
    {
        Gate::authorize('manage', [WorkspaceInvitation::class, $workspace]);

        if ($invitation->workspace_id !== $workspace->id) {
            abort(404);
        }

        if ($invitation->isPending()) {
            $invitation->update(['revoked_at' => now()]);

            $recordActivity->handle(
                $workspace->id,
                $request->user(),
                $invitation,
                'workspace.invitation_revoked',
                ['invited_email' => $invitation->email]
            );
        }

        return back()->with('success', 'Invitation revoked.');
    }

    /**
     * Resend the specified invitation.
     */
    public function resend(Request $request, Workspace $workspace, WorkspaceInvitation $invitation): RedirectResponse
    {
        Gate::authorize('manage', [WorkspaceInvitation::class, $workspace]);

        if ($invitation->workspace_id !== $workspace->id) {
            abort(404);
        }

        if (! $invitation->isPending()) {
            return back()->withErrors(['error' => 'Cannot resend a non-pending invitation.']);
        }

        // We can't reuse the original token because we only store the hash.
        // We must generate a new token and update the hash.
        $token = Str::random(40);
        $tokenHash = hash('sha256', $token);

        $invitation->update([
            'token_hash' => $tokenHash,
            'expires_at' => now()->addDays(7), // reset expiry
        ]);

        $acceptUrl = URL::signedRoute('workspaces.invitations.accept', [
            'invitation' => $invitation->public_id,
            'token' => $token,
        ]);

        Mail::to($invitation->email)->send(new WorkspaceInvitationMail($invitation, $acceptUrl));

        return back()->with('success', 'Invitation resent successfully.');
    }
}
