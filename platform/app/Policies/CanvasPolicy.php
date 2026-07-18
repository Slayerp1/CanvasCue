<?php

namespace App\Policies;

use App\Models\Canvas;
use App\Models\Project;
use App\Models\User;

class CanvasPolicy
{
    public function viewAny(User $user, Project $project): bool
    {
        return $user->can('view', $project);
    }

    public function view(User $user, Canvas $canvas): bool
    {
        return $user->can('view', $canvas->project);
    }

    public function create(User $user, Project $project): bool
    {
        return $project->archived_at === null
            && $user->can('update', $project);
    }

    public function update(User $user, Canvas $canvas): bool
    {
        return $canvas->archived_at === null
            && $canvas->project->archived_at === null
            && $user->can('update', $canvas->project);
    }

    public function archive(User $user, Canvas $canvas): bool
    {
        return $canvas->archived_at === null
            && $canvas->project->archived_at === null
            && $user->can('archive', $canvas->project);
    }

    public function restore(User $user, Canvas $canvas): bool
    {
        return $canvas->archived_at !== null
            && $canvas->project->archived_at === null
            && $user->can('update', $canvas->project);
    }
}
