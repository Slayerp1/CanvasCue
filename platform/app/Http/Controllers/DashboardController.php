<?php

namespace App\Http\Controllers;

use App\Models\Canvas;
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
            'canvasCount' => fn () => $workspace ? $workspace->canvases()->count() : 0,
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
     * @return array<int, array{id: string, name: string, description: string|null, color: string|null, visibility: string, archivedAt: string|null, createdAt: string|null, canvasCount: int, canvases: array<int, array{id: string, title: string, normalizedUrl: string, status: string, createdAt: string|null}>, canUpdate: bool, canArchive: bool, canRestore: bool, canCreateCanvas: bool}>
     */
    private function projects(Workspace $workspace): array
    {
        $user = request()->user();

        return $workspace->projects()
            ->withCount('canvases')
            ->with(['canvases' => fn ($query) => $query
                ->latest()
                ->limit(5)
                ->select(['id', 'public_id', 'project_id', 'title', 'normalized_url', 'status', 'created_at'])])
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
                'canvasCount' => $project->canvases_count,
                'canvases' => $project->canvases->map(fn (Canvas $canvas): array => [
                    'id' => $canvas->public_id,
                    'title' => $canvas->title,
                    'normalizedUrl' => $canvas->normalized_url,
                    'status' => $canvas->status,
                    'createdAt' => $canvas->created_at?->toISOString(),
                ])->all(),
                'canUpdate' => Gate::forUser($user)->allows('update', $project),
                'canArchive' => Gate::forUser($user)->allows('archive', $project),
                'canRestore' => Gate::forUser($user)->allows('restore', $project),
                'canCreateCanvas' => Gate::forUser($user)->allows('create', [Canvas::class, $project]),
            ])
            ->all();
    }
}
