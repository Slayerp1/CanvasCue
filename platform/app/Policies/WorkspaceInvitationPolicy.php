<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Workspace;

class WorkspaceInvitationPolicy
{
    /**
     * Determine whether the user can manage invitations for the workspace.
     */
    public function manage(User $user, Workspace $workspace): bool
    {
        return $user->canManageWorkspace($workspace);
    }
}
