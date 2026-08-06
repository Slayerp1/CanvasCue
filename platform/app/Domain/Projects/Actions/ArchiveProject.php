<?php

namespace App\Domain\Projects\Actions;

use App\Domain\Activity\Actions\RecordActivity;
use App\Models\Project;
use App\Models\User;

class ArchiveProject
{
    public function __construct(private readonly RecordActivity $recordActivity) {}

    public function handle(Project $project, User $actor): Project
    {
        if ($project->archived_at === null) {
            $project->forceFill(['archived_at' => now()])->save();

            $this->recordActivity->handle(
                $project->workspace_id,
                $actor,
                $project,
                'project.archived',
                ['project_name' => $project->name]
            );
        }

        return $project;
    }
}
