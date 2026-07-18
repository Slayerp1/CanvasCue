<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\Workspace;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $workspace = $this->currentWorkspace($request);

        return Inertia::render('dashboard', [
            'projects' => fn () => $workspace ? $this->projects($workspace) : [],
            'projectCount' => fn () => $workspace ? $workspace->projects()->count() : 0,
            'canCreateProjects' => fn () => $workspace
                ? Gate::forUser($request->user())->allows('create', [Project::class, $workspace])
                : false,
        ]);
    }

    private function currentWorkspace(Request $request): ?Workspace
    {
        $membership = $request->user()
            ?->workspaceMemberships()
            ->with('workspace')
            ->oldest('workspace_members.id')
            ->first();

        return $membership?->workspace;
    }

    /**
     * @return array<int, array{id: string, name: string, description: string|null, color: string|null, visibility: string, archivedAt: string|null, createdAt: string|null, canUpdate: bool, canArchive: bool, canRestore: bool}>
     */
    private function projects(Workspace $workspace): array
    {
        $user = request()->user();

        return $workspace->projects()
            ->latest()
            ->limit(10)
            ->get(['id', 'public_id', 'workspace_id', 'created_by_user_id', 'name', 'description', 'color', 'visibility', 'archived_at', 'created_at'])
            ->map(fn (Project $project): array => [
                'id' => $project->public_id,
                'name' => $project->name,
                'description' => $project->description,
                'color' => $project->color,
                'visibility' => $project->visibility,
                'archivedAt' => $project->archived_at?->toISOString(),
                'createdAt' => $project->created_at?->toISOString(),
                'canUpdate' => Gate::forUser($user)->allows('update', $project),
                'canArchive' => Gate::forUser($user)->allows('archive', $project),
                'canRestore' => Gate::forUser($user)->allows('restore', $project),
            ])
            ->all();
    }
}
