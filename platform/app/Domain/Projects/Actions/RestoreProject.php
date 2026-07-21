<?php

namespace App\Domain\Projects\Actions;

use App\Models\Project;

class RestoreProject
{
    public function handle(Project $project): Project
    {
        if ($project->archived_at !== null) {
            $project->forceFill(['archived_at' => null])->save();
        }

        return $project;
    }
}
