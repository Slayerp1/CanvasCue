<?php

namespace App\Http\Controllers\Projects;

use App\Domain\Projects\Actions\ArchiveProject;
use App\Domain\Projects\Actions\CreateProject;
use App\Domain\Projects\Actions\RestoreProject;
use App\Domain\Projects\Actions\UpdateProject;
use App\Http\Controllers\Controller;
use App\Http\Requests\Projects\StoreProjectRequest;
use App\Http\Requests\Projects\UpdateProjectRequest;
use App\Models\Canvas;
use App\Models\Project;
use App\Models\Workspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ProjectController extends Controller
{
    public function show(Request $request, Project $project): Response
    {
        Gate::forUser($request->user())->authorize('view', $project);

        $user = $request->user();
        $canvasFilter = $request->query('canvas_filter', 'active');
        $canvasFilter = in_array($canvasFilter, ['active', 'archived', 'all'], true) ? $canvasFilter : 'active';

        $canvases = $project->canvases()
            ->when($canvasFilter === 'archived', fn ($q) => $q->whereNotNull('archived_at'))
            ->when($canvasFilter === 'active', fn ($q) => $q->whereNull('archived_at'))
            ->withCount(['versions', 'commentThreads'])
            ->with('thumbnailAsset')
            ->latest()
            ->get(['id', 'public_id', 'project_id', 'title', 'normalized_url', 'status', 'archived_at', 'created_at', 'thumbnail_asset_id', 'guest_access_mode', 'guest_commenting_enabled', 'feedback_deadline_at'])
            ->map(fn (Canvas $canvas) => [
                'id' => $canvas->public_id,
                'title' => $canvas->title,
                'normalizedUrl' => $canvas->normalized_url,
                'thumbnailUrl' => $canvas->thumbnailAsset
                    ? ($canvas->thumbnailAsset->disk === 'public'
                        ? "/storage/{$canvas->thumbnailAsset->path}"
                        : Storage::disk($canvas->thumbnailAsset->disk)->url($canvas->thumbnailAsset->path))
                    : null,
                'status' => $canvas->status,
                'versionsCount' => $canvas->versions_count ?? 1,
                'commentsCount' => $canvas->comment_threads_count ?? 0,
                'archivedAt' => $canvas->archived_at?->toISOString(),
                'createdAt' => $canvas->created_at?->toISOString(),
                'canArchive' => Gate::forUser($user)->allows('archive', $canvas),
                'canRestore' => Gate::forUser($user)->allows('restore', $canvas),
                'guestAccessMode' => $canvas->guest_access_mode,
                'guestCommentingEnabled' => $canvas->guest_commenting_enabled,
                'feedbackDeadlineAt' => $canvas->feedback_deadline_at?->toISOString(),
            ])
            ->all();

        return Inertia::render('projects/show', [
            'project' => [
                'id' => $project->public_id,
                'name' => $project->name,
                'description' => $project->description,
                'color' => $project->color,
                'visibility' => $project->visibility,
                'archivedAt' => $project->archived_at?->toISOString(),
                'createdAt' => $project->created_at?->toISOString(),
                'canvasCount' => $project->canvases()->count(),
                'canvases' => $canvases,
                'canUpdate' => Gate::forUser($user)->allows('update', $project),
                'canArchive' => Gate::forUser($user)->allows('archive', $project),
                'canRestore' => Gate::forUser($user)->allows('restore', $project),
                'canCreateCanvas' => Gate::forUser($user)->allows('create', [Canvas::class, $project]),
            ],
            'canvasFilter' => $canvasFilter,
        ]);
    }

    public function store(StoreProjectRequest $request, Workspace $workspace, CreateProject $createProject): RedirectResponse
    {
        $createProject->handle($workspace, $request->user(), $request->validated());

        return to_route('dashboard')->with('status', 'project-created');
    }

    public function update(UpdateProjectRequest $request, Project $project, UpdateProject $updateProject): RedirectResponse
    {
        $updateProject->handle($project, $request->validated());

        if ($request->boolean('redirect_back')) {
            return back()->with('status', 'project-updated')->with('success', 'Successfully updated project.');
        }

        return to_route('dashboard')->with('status', 'project-updated')->with('success', 'Successfully updated project.');
    }

    public function archive(Request $request, Project $project, ArchiveProject $archiveProject): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('archive', $project);

        $archiveProject->handle($project);

        return to_route('dashboard')->with('status', 'project-archived');
    }

    public function restore(Request $request, Project $project, RestoreProject $restoreProject): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('restore', $project);

        $restoreProject->handle($project);

        return to_route('dashboard')->with('status', 'project-restored');
    }

    public function destroy(Request $request, Project $project): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('delete', $project);

        $name = $project->name;
        $project->delete();

        return to_route('dashboard')->with('success', "Successfully deleted project: {$name}");
    }
}
