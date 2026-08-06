<?php

namespace App\Domain\Projects\Actions;

use App\Domain\Activity\Actions\RecordActivity;
use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;

class CreateProject
{
    public function __construct(private readonly RecordActivity $recordActivity) {}

    /**
     * @param  array{name: string, description?: string|null, color?: string|null, visibility?: string|null, member_ids?: string[]|null}  $data
     */
    public function handle(Workspace $workspace, User $creator, array $data): Project
    {
        $visibility = $data['visibility'] ?? Project::VISIBILITY_WORKSPACE;

        $project = Project::create([
            'workspace_id' => $workspace->id,
            'created_by_user_id' => $creator->id,
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'color' => $data['color'] ?? null,
            'visibility' => $visibility,
        ]);

        if ($visibility === Project::VISIBILITY_RESTRICTED) {
            $memberIds = $data['member_ids'] ?? [];

            // Convert public IDs to internal user IDs
            $userIds = empty($memberIds) ? [] : User::whereIn('public_id', $memberIds)->pluck('id')->toArray();

            // Ensure the creator always has access to their own restricted project
            if (! in_array($creator->id, $userIds, true)) {
                $userIds[] = $creator->id;
            }

            $project->members()->attach($userIds);
        }

        $this->recordActivity->handle(
            $workspace->id,
            $creator,
            $project,
            'project.created',
            ['project_name' => $project->name]
        );

        return $project;
    }
}
