<?php

namespace App\Domain\Projects\Actions;

use App\Models\Project;

class ArchiveProject
{
    public function handle(Project $project): Project
    {
        if ($project->archived_at === null) {
            $project->forceFill(['archived_at' => now()])->save();
        }

        return $project;
    }
}
