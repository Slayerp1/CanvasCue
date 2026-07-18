<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;

class WorkspacePolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Workspace $workspace): bool
    {
        return $user->belongsToWorkspace($workspace);
    }

    public function update(User $user, Workspace $workspace): bool
    {
        return $user->canManageWorkspace($workspace);
    }

    public function delete(User $user, Workspace $workspace): bool
    {
        return $user->workspaceRole($workspace) === WorkspaceMember::ROLE_OWNER;
    }

    public function invite(User $user, Workspace $workspace): bool
    {
        return $user->canManageWorkspace($workspace);
    }

    public function manageMembers(User $user, Workspace $workspace): bool
    {
        return $user->canManageWorkspace($workspace);
    }
}
