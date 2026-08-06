<?php

namespace App\Domain\Projects\Actions;

use App\Domain\Activity\Actions\RecordActivity;
use App\Models\Project;
use App\Models\User;

class UpdateProject
{
    public function __construct(private readonly RecordActivity $recordActivity) {}

    /**
     * @param  array{name: string, description?: string|null, color?: string|null, visibility?: string|null, member_ids?: string[]|null}  $data
     */
    public function handle(Project $project, User $actor, array $data): Project
    {
        $updateData = [
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'color' => $data['color'] ?? null,
        ];

        if (isset($data['visibility'])) {
            $updateData['visibility'] = $data['visibility'];
        }

        $project->update($updateData);

        if (isset($data['visibility'])) {
            if ($data['visibility'] === Project::VISIBILITY_RESTRICTED) {
                $memberIds = $data['member_ids'] ?? [];

                // Convert public IDs to internal user IDs
                $userIds = empty($memberIds) ? [] : User::whereIn('public_id', $memberIds)->pluck('id')->toArray();

                // Always ensure the creator maintains access
                if (! in_array($project->created_by_user_id, $userIds, true)) {
                    $userIds[] = $project->created_by_user_id;
                }

                // Sync the members
                $project->members()->sync($userIds);
            } else {
                // If switched back to workspace, clear all specific members
                $project->members()->detach();
            }
        }

        $this->recordActivity->handle(
            $project->workspace_id,
            $actor,
            $project,
            'project.updated',
            ['project_name' => $project->name]
        );

        return $project;
    }
}
