<?php

namespace App\Policies;

use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;

class ProjectPolicy
{
    public function viewAny(User $user, Workspace $workspace): bool
    {
        return $user->belongsToWorkspace($workspace);
    }

    public function view(User $user, Project $project): bool
    {
        if (! $user->belongsToWorkspace($project->workspace)) {
            return false;
        }

        if ($project->visibility === Project::VISIBILITY_RESTRICTED) {
            return $project->members()->where('user_id', $user->id)->exists();
        }

        return true;
    }

    public function create(User $user, Workspace $workspace): bool
    {
        return $user->canCreateWorkspaceContent($workspace);
    }

    public function update(User $user, Project $project): bool
    {
        return $project->archived_at === null && $this->canManageProject($user, $project);
    }

    public function archive(User $user, Project $project): bool
    {
        return $project->archived_at === null && $this->canManageProject($user, $project);
    }

    public function restore(User $user, Project $project): bool
    {
        return $project->archived_at !== null && $this->canManageProject($user, $project);
    }

    public function delete(User $user, Project $project): bool
    {
        return $this->canManageProject($user, $project);
    }

    private function canManageProject(User $user, Project $project): bool
    {
        if ($project->visibility === Project::VISIBILITY_RESTRICTED && ! $project->members()->where('user_id', $user->id)->exists()) {
            return false;
        }

        $role = $user->workspaceRole($project->workspace);

        return in_array($role, [
            WorkspaceMember::ROLE_OWNER,
            WorkspaceMember::ROLE_ADMIN,
        ], true) || ($role === WorkspaceMember::ROLE_MEMBER && $project->created_by_user_id === $user->id);
    }
}
