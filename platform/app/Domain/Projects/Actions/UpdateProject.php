<?php

namespace App\Domain\Projects\Actions;

use App\Models\Project;

class UpdateProject
{
    /**
     * @param  array{name: string, description?: string|null, color?: string|null}  $data
     */
    public function handle(Project $project, array $data): Project
    {
        $project->update([
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'color' => $data['color'] ?? null,
        ]);

        return $project;
    }
}
