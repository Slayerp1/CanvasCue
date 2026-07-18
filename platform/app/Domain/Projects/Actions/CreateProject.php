<?php

namespace App\Domain\Projects\Actions;

use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;

class CreateProject
{
    /**
     * @param  array{name: string, description?: string|null, color?: string|null}  $data
     */
    public function handle(Workspace $workspace, User $creator, array $data): Project
    {
        return Project::create([
            'workspace_id' => $workspace->id,
            'created_by_user_id' => $creator->id,
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'color' => $data['color'] ?? null,
            'visibility' => Project::VISIBILITY_WORKSPACE,
        ]);
    }
}
