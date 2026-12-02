<?php

namespace App\Policies;

use App\Models\Canvas;
use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;

class CanvasPolicy
{
    public function viewAny(User $user, Project $project): bool
    {
        return $user->can('view', $project);
    }

    public function view(User $user, Canvas $canvas): bool
    {
        if (! $canvas->privateVisibleTo($user)) {
            return false;
        }

        if (! $canvas->project) {
            return $user->can('view', $canvas->workspace);
        }

        return $user->can('view', $canvas->project);
    }

    public function create(User $user, Project $project): bool
    {
        return $project->archived_at === null
            && $user->can('update', $project);
    }

    public function createGlobal(User $user, Workspace $workspace): bool
    {
        return $user->can('view', $workspace);
    }

    public function update(User $user, Canvas $canvas): bool
    {
        if (! $canvas->privateVisibleTo($user)) {
            return false;
        }

        // A canvas's own author may always manage it (for example, make it "Only me").
        // Authors keep control only while they can still see the canvas (a restricted or private project can
        // exclude them later; security review 2026-12-02).
        if ($canvas->created_by_user_id === $user->id && $canvas->project?->archived_at === null && $user->belongsToWorkspace($canvas->workspace) && $this->view($user, $canvas)) {
            return true;
        }

        if (! $canvas->project) {
            return $user->can('view', $canvas->workspace);
        }

        return $canvas->project->archived_at === null
            && $user->can('update', $canvas->project);
    }

    public function archive(User $user, Canvas $canvas): bool
    {
        if (! $canvas->privateVisibleTo($user)) {
            return false;
        }

        if (! $canvas->project) {
            return $canvas->archived_at === null && $user->can('view', $canvas->workspace);
        }

        return $canvas->archived_at === null
            && $canvas->project->archived_at === null
            && $user->can('archive', $canvas->project);
    }

    public function restore(User $user, Canvas $canvas): bool
    {
        if (! $canvas->privateVisibleTo($user)) {
            return false;
        }

        if (! $canvas->project) {
            return $canvas->archived_at !== null && $user->can('view', $canvas->workspace);
        }

        return $canvas->archived_at !== null
            && $canvas->project->archived_at === null
            && $user->can('update', $canvas->project);
    }

    public function delete(User $user, Canvas $canvas): bool
    {
        if (! $canvas->privateVisibleTo($user)) {
            return false;
        }

        if (! $canvas->project) {
            return $user->can('view', $canvas->workspace);
        }

        return $canvas->project->archived_at === null
            && $user->can('archive', $canvas->project);
    }
}
