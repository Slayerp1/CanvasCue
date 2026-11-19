<?php

namespace App\Http\Controllers\Projects;

use App\Domain\Activity\Actions\RecordActivity;
use App\Domain\Projects\Actions\ArchiveProject;
use App\Domain\Projects\Actions\CreateProject;
use App\Domain\Projects\Actions\RestoreProject;
use App\Domain\Projects\Actions\UpdateProject;
use App\Http\Controllers\Controller;
use App\Http\Requests\Projects\StoreProjectRequest;
use App\Http\Requests\Projects\UpdateProjectRequest;
use App\Models\Canvas;
use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ProjectController extends Controller
{
    public function show(Request $request, Project $project): Response|RedirectResponse
    {
        if ($project->visibility !== Project::VISIBILITY_PUBLIC) {
            if (! auth()->check()) {
                return redirect()->route('login');
            }
            Gate::forUser($request->user())->authorize('view', $project);
        } else {
            // If the project is public and the user is a guest:
            // Redirect them to the canvas review surface directly instead of the project dashboard.
            if (! auth()->check()) {
                $latestCanvas = $project->canvases()->visibleTo(null)->latest()->first();
                if ($latestCanvas) {
                    return redirect()->route('canvases.review', $latestCanvas);
                }

                // If the public project has no canvases yet, redirecting to login is safer
                return redirect()->route('login');
            }
        }

        $user = $request->user();
        $canvasFilter = $request->query('canvas_filter', 'active');
        $canvasFilter = in_array($canvasFilter, ['active', 'archived', 'all'], true) ? $canvasFilter : 'active';

        $canvases = $project->canvases()
            ->visibleTo($request->user())
            ->when($canvasFilter === 'archived', fn ($q) => $q->whereNotNull('archived_at'))
            ->when($canvasFilter === 'active', fn ($q) => $q->whereNull('archived_at'))
            ->withCount(['versions', 'commentThreads'])
            ->with(['thumbnailAsset', 'invitations'])
            ->latest()
            ->get(['id', 'public_id', 'project_id', 'title', 'normalized_url', 'status', 'archived_at', 'created_at', 'thumbnail_asset_id', 'guest_access_mode', 'guest_commenting_enabled', 'feedback_deadline_at'])
            ->map(function (Canvas $canvas) use ($user): array {
                $viewers = [];

                return [
                    'id' => $canvas->public_id,
                    'title' => $canvas->title,
                    'normalizedUrl' => $canvas->normalized_url,
                    'thumbnailUrl' => $canvas->thumbnailUrl(),
                    'canvasType' => $canvas->type,
                    'extensionOnly' => $canvas->isExtensionOnly(),
                    'status' => $canvas->status,
                    'versionsCount' => $canvas->versions_count ?? 1,
                    'commentsCount' => $canvas->comment_threads_count ?? 0,
                    'archivedAt' => $canvas->archived_at?->toISOString(),
                    'createdAt' => $canvas->created_at?->toISOString(),
                    'canArchive' => $user ? Gate::forUser($user)->allows('archive', $canvas) : false,
                    'canRestore' => $user ? Gate::forUser($user)->allows('restore', $canvas) : false,
                    'guestAccessMode' => $canvas->guest_access_mode,
                    'isPrivate' => (bool) $canvas->is_private,
                    'guestCommentingEnabled' => $canvas->guest_commenting_enabled,
                    'feedbackDeadlineAt' => $canvas->feedback_deadline_at?->toISOString(),
                    'canUpdate' => $user ? Gate::forUser($user)->allows('update', $canvas) : false,
                    'viewers' => $viewers,
                ];
            })
            ->all();

        return Inertia::render('projects/show', [
            'project' => [
                'id' => $project->public_id,
                'name' => $project->name,
                // Breadcrumb trail of parent projects this viewer can see (nearest last).
                'ancestors' => $this->ancestors($project, $user),
                'children' => $project->children()
                    ->whereNull('archived_at')
                    ->withCount('canvases')
                    ->orderBy('name')
                    ->get()
                    ->filter(fn (Project $child): bool => $user !== null && Gate::forUser($user)->allows('view', $child))
                    ->map(fn (Project $child): array => ['id' => $child->public_id, 'name' => $child->name, 'canvasCount' => $child->canvases_count])
                    ->values()
                    ->all(),
                'canCreateSubproject' => $user !== null && $project->archived_at === null
                    && Gate::forUser($user)->allows('update', $project) && $project->depth() < Project::MAX_DEPTH,
                'workspaceId' => $project->workspace->public_id,
                'description' => $project->description,
                'color' => $project->color,
                'visibility' => $project->visibility,
                'archivedAt' => $project->archived_at?->toISOString(),
                'createdAt' => $project->created_at?->toISOString(),
                'canvasCount' => $project->canvases()->visibleTo($request->user())->count(),
                'canvases' => $canvases,
                'canUpdate' => $user ? Gate::forUser($user)->allows('update', $project) : false,
                'canArchive' => $user ? Gate::forUser($user)->allows('archive', $project) : false,
                'canRestore' => $user ? Gate::forUser($user)->allows('restore', $project) : false,
                'canDelete' => $user ? Gate::forUser($user)->allows('delete', $project) : false,
                'canCreateCanvas' => $user ? Gate::forUser($user)->allows('create', [Canvas::class, $project]) : false,
            ],
            'canvasFilter' => $canvasFilter,
        ]);
    }

    public function store(StoreProjectRequest $request, Workspace $workspace, CreateProject $createProject): RedirectResponse
    {
        $parent = $request->parentProject();
        $project = $createProject->handle($workspace, $request->user(), $request->validated(), $parent);

        // A new sub-project opens straight away so it can be named.
        if ($parent !== null) {
            return to_route('projects.show', $project->public_id)->with('status', 'project-created');
        }

        return to_route('dashboard')->with('status', 'project-created');
    }

    /** @return list<array{id: string, name: string}> */
    private function ancestors(Project $project, ?User $user): array
    {
        $trail = [];
        $current = $project->parent;
        while ($current !== null && count($trail) < Project::MAX_DEPTH) {
            if ($user === null || ! Gate::forUser($user)->allows('view', $current)) {
                break;
            }
            array_unshift($trail, ['id' => $current->public_id, 'name' => $current->name]);
            $current = $current->parent;
        }

        return $trail;
    }

    public function update(UpdateProjectRequest $request, Project $project, UpdateProject $updateProject): RedirectResponse
    {
        $updateProject->handle($project, $request->user(), $request->validated());

        if ($request->boolean('redirect_back')) {
            $message = $request->input('flash_message') ?? 'Successfully updated project.';

            return back()->with('status', 'project-updated')->with('success', $message);
        }

        return to_route('dashboard')->with('status', 'project-updated')->with('success', 'Successfully updated project.');
    }

    public function archive(Request $request, Project $project, ArchiveProject $archiveProject): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('archive', $project);

        $archiveProject->handle($project, $request->user());

        return back()->with('status', 'project-archived')->with('info', "{$project->name} has been archived.");
    }

    public function restore(Request $request, Project $project, RestoreProject $restoreProject): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('restore', $project);

        $restoreProject->handle($project, $request->user());

        return back()->with('status', 'project-restored')->with('success', "{$project->name} has been restored.");
    }

    public function destroy(Request $request, Project $project, RecordActivity $recordActivity): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('delete', $project);

        $name = $project->name;
        $workspaceId = $project->workspace_id;

        $project->delete();

        $recordActivity->handle(
            $workspaceId,
            $request->user(),
            $project,
            'project.deleted',
            ['project_name' => $name]
        );

        return to_route('dashboard')->with('status', 'project-deleted')->with('info', "{$name} has been deleted.");
    }
}
