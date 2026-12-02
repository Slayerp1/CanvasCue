<?php

namespace App\Domain\Projects\Actions;

use App\Domain\Activity\Actions\RecordActivity;
use App\Domain\Realtime\Contracts\TerminatesRealtimeConnections;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class UpdateProject
{
    public function __construct(
        private readonly RecordActivity $recordActivity,
        private readonly TerminatesRealtimeConnections $realtimeConnections,
    ) {}

    /**
     * @param  array{name: string, description?: string|null, color?: string|null, visibility?: string|null, member_ids?: string[]|null}  $data
     */
    public function handle(Project $project, User $actor, array $data): Project
    {
        $revokedUserIds = DB::transaction(function () use ($project, $actor, $data): array {
            $previousAuthorizedUserIds = isset($data['visibility'])
                ? $this->authorizedUserIds($project, $project->visibility)
                : [];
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
                    $userIds = empty($memberIds) ? [] : // Only people in this workspace can be project members.
                        User::whereIn('public_id', $memberIds)->whereHas('workspaceMemberships', fn ($query) => $query->where('workspace_id', $project->workspace_id))->pluck('id')->toArray();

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

            if (! isset($data['visibility'])) {
                return [];
            }

            $currentAuthorizedUserIds = $this->authorizedUserIds($project->refresh(), $project->visibility);

            return array_values(array_diff($previousAuthorizedUserIds, $currentAuthorizedUserIds));
        });

        User::query()
            ->whereIn('id', $revokedUserIds)
            ->get()
            ->each(fn (User $user) => $this->realtimeConnections->terminate($user));

        return $project->refresh();
    }

    /**
     * @return array<int, int>
     */
    private function authorizedUserIds(Project $project, string $visibility): array
    {
        if ($visibility === Project::VISIBILITY_RESTRICTED) {
            return $project->members()->pluck('users.id')->map(fn ($id): int => (int) $id)->all();
        }

        return $project->workspace
            ->members()
            ->pluck('user_id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }
}
