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
    public function handle(Workspace $workspace, User $creator, array $data, ?Project $parent = null): Project
    {
        abort_if($parent !== null && $parent->workspace_id !== $workspace->id, 404);

        // Sub-projects start with their parent's visibility (and members, below) unless told otherwise.
        $visibility = $data['visibility'] ?? $parent?->visibility ?? Project::VISIBILITY_WORKSPACE;
        if ($visibility === Project::VISIBILITY_PUBLIC) {
            $visibility = Project::VISIBILITY_WORKSPACE;
        }

        $project = Project::create([
            'workspace_id' => $workspace->id,
            'parent_project_id' => $parent?->id,
            'created_by_user_id' => $creator->id,
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'color' => $data['color'] ?? null,
            'visibility' => $visibility,
        ]);

        if ($visibility === Project::VISIBILITY_RESTRICTED) {
            $memberIds = $data['member_ids'] ?? [];

            // Convert public IDs to internal user IDs
            $userIds = empty($memberIds) ? [] : // Only people in this workspace can be project members.
                User::whereIn('public_id', $memberIds)->whereHas('workspaceMemberships', fn ($query) => $query->where('workspace_id', $workspace->id))->pluck('id')->toArray();
            if ($parent !== null && empty($memberIds) && $parent->visibility === Project::VISIBILITY_RESTRICTED) {
                $userIds = $parent->members()->pluck('users.id')->all();
            }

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
