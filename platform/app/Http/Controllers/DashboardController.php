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
        $canvasFilter = $this->canvasFilter($request);
        $refine = $this->refineFilters($request);

        return Inertia::render('dashboard', [
            'projects' => fn () => $workspace ? $this->projects($workspace, $canvasFilter, $refine) : [],
            'unassignedCanvases' => fn () => $workspace ? $this->unassignedCanvases($workspace, $canvasFilter, $refine) : [],
            'projectCount' => fn () => $workspace ? $workspace->projects()->count() : 0,
            'canvasCount' => fn () => $workspace ? $workspace->canvases()->visibleTo($request->user())->count() : 0,
            'canvasFilter' => $canvasFilter,
            'canvasTypeFilter' => $refine['type'],
            'createdFilter' => $refine['created'],
            'canCreateProjects' => fn () => $workspace
                ? Gate::forUser($request->user())->allows('create', [Project::class, $workspace])
                : false,
            'workspaceMembers' => fn () => $workspace ? $this->workspaceMembers($workspace) : [],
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

    private function workspaceMembers(Workspace $workspace): array
    {
        return $workspace->members()
            ->with('user:id,public_id,name,email')
            ->get()
            ->map(fn ($membership) => [
                'id' => $membership->user->public_id,
                'name' => $membership->user->name,
                'email' => $membership->user->email,
                'role' => $membership->role,
            ])
            ->all();
    }

    private function canvasFilter(Request $request): string
    {
        $filter = $request->query('canvas_filter', 'active');

        return in_array($filter, ['active', 'archived', 'all'], true) ? $filter : 'active';
    }

    /**
     * Narrowing filters from the dashboard toolbar. Unknown values fall back to "everything".
     *
     * @return array{type: string, created: string}
     */
    private function refineFilters(Request $request): array
    {
        $type = (string) $request->query('canvas_type', 'all');
        $created = (string) $request->query('created', 'any');

        return [
            'type' => in_array($type, ['all', Canvas::TYPE_WEBSITE, Canvas::TYPE_IMAGE, Canvas::TYPE_PDF, Canvas::TYPE_EMAIL, Canvas::TYPE_SITE], true) ? $type : 'all',
            'created' => in_array($created, ['any', '7d', '30d', '90d'], true) ? $created : 'any',
        ];
    }

    /** @param  array{type: string, created: string}  $refine */
    private function applyRefineFilters($query, array $refine)
    {
        return $query
            ->when($refine['type'] !== 'all', fn ($q) => $q->where('type', $refine['type']))
            ->when($refine['created'] !== 'any', fn ($q) => $q->where('created_at', '>=', now()->subDays((int) rtrim($refine['created'], 'd'))));
    }

    /**
     * @return array<int, array{id: string, name: string, description: string|null, color: string|null, visibility: string, archivedAt: string|null, createdAt: string|null, canvasCount: int, canvases: array<int, array{id: string, title: string, normalizedUrl: string, status: string, archivedAt: string|null, createdAt: string|null, canArchive: bool, canRestore: bool}>, canUpdate: bool, canArchive: bool, canRestore: bool, canCreateCanvas: bool}>
     */
    /** @param  array{type: string, created: string}  $refine */
    private function projects(Workspace $workspace, string $canvasFilter, array $refine): array
    {
        $user = request()->user();

        return $workspace->projects()
            ->withCount(['canvases' => fn ($query) => $query->visibleTo($user)])
            // Full rows: the type, privacy and owner columns feed the card and the permission checks.
            ->with(['canvases' => fn ($query) => $this->applyRefineFilters($this->applyCanvasFilter($query->visibleTo($user), $canvasFilter), $refine)
                ->withCount('versions')
                ->with(['thumbnailAsset', 'latestThumbnailJob', 'invitations', 'creator:id,public_id,name'])
                ->latest(),
                // Project members are users already (project_members pivot).
                'members:id,public_id,name',
                'workspace.members.user:id,public_id,name,email',
                'parent:id,public_id'])
            ->latest()
            ->limit(50)
            ->get(['id', 'public_id', 'workspace_id', 'parent_project_id', 'created_by_user_id', 'name', 'description', 'color', 'visibility', 'archived_at', 'created_at'])
            // Restricted projects (and their canvases) only for people who may see them.
            ->filter(fn (Project $project): bool => $user !== null && Gate::forUser($user)->allows('view', $project))
            ->take(10)
            ->map(fn (Project $project): array => [
                'id' => $project->public_id,
                'parentId' => $project->parent?->public_id,
                'name' => $project->name,
                'description' => $project->description,
                'color' => $project->color,
                'visibility' => $project->visibility,
                'members' => $project->visibility === Project::VISIBILITY_RESTRICTED
                    ? $project->members->map(fn ($member) => [
                        'id' => $member->public_id,
                        'name' => $member->name,
                    ])->values()->all()
                    : [],
                'archivedAt' => $project->archived_at?->toISOString(),
                'createdAt' => $project->created_at?->toISOString(),
                'canvasCount' => $project->canvases_count,
                'canvases' => $project->canvases->map(function (Canvas $canvas) use ($user, $project): array {
                    $viewers = [];

                    return [
                        'id' => $canvas->public_id,
                        'projectId' => $project->public_id,
                        'title' => $canvas->title,
                        'normalizedUrl' => $canvas->normalized_url,
                        'thumbnailUrl' => $canvas->thumbnailUrl(),
                        'previewFailed' => $canvas->previewFailed(),
                        'canvasType' => $canvas->type,
                        'extensionOnly' => $canvas->isExtensionOnly(),
                        'status' => $canvas->status,
                        'versionsCount' => $canvas->versions_count ?? 1,
                        'archivedAt' => $canvas->archived_at?->toISOString(),
                        'createdAt' => $canvas->created_at?->toISOString(),
                        'canUpdate' => $user ? Gate::forUser($user)->allows('update', $canvas) : false,
                        'canArchive' => $user ? Gate::forUser($user)->allows('archive', $canvas) : false,
                        'canRestore' => $user ? Gate::forUser($user)->allows('restore', $canvas) : false,
                        'canDelete' => $user ? Gate::forUser($user)->allows('delete', $canvas) : false,
                        'createdBy' => $canvas->creator?->name,
                        'guestAccessMode' => $canvas->guest_access_mode,
                        'isPrivate' => (bool) $canvas->is_private,
                        'guestCommentingEnabled' => $canvas->guest_commenting_enabled,
                        'feedbackDeadlineAt' => $canvas->feedback_deadline_at?->toISOString(),
                        'viewers' => $viewers,
                    ];
                })->all(),
                'canUpdate' => Gate::forUser($user)->allows('update', $project),
                'canArchive' => Gate::forUser($user)->allows('archive', $project),
                'canRestore' => Gate::forUser($user)->allows('restore', $project),
                'canDelete' => Gate::forUser($user)->allows('delete', $project),
                'canCreateCanvas' => Gate::forUser($user)->allows('create', [Canvas::class, $project]),
            ])
            ->values()
            ->all();
    }

    private function applyCanvasFilter($query, string $canvasFilter)
    {
        return match ($canvasFilter) {
            'archived' => $query->whereNotNull('archived_at'),
            'all' => $query,
            default => $query->whereNull('archived_at'),
        };
    }

    /** @param  array{type: string, created: string}  $refine */
    private function unassignedCanvases(Workspace $workspace, string $canvasFilter, array $refine): array
    {
        $user = request()->user();

        return $workspace->canvases()
            ->visibleTo($user)
            ->whereNull('project_id')
            ->when($canvasFilter === 'archived', fn ($q) => $q->whereNotNull('archived_at'))
            ->when($canvasFilter === 'active', fn ($q) => $q->whereNull('archived_at'))
            ->tap(fn ($q) => $this->applyRefineFilters($q, $refine))
            ->withCount(['versions', 'commentThreads'])
            ->with(['thumbnailAsset', 'latestThumbnailJob', 'invitations', 'creator:id,public_id,name'])
            ->latest()
            ->limit(10)
            ->get()
            ->map(function (Canvas $canvas) use ($user): array {
                $viewers = [];

                return [
                    'id' => $canvas->public_id,
                    'projectId' => null,
                    'title' => $canvas->title,
                    'normalizedUrl' => $canvas->normalized_url,
                    'thumbnailUrl' => $canvas->thumbnailUrl(),
                    'previewFailed' => $canvas->previewFailed(),
                    'canvasType' => $canvas->type,
                    'extensionOnly' => $canvas->isExtensionOnly(),
                    'status' => $canvas->status,
                    'versionsCount' => $canvas->versions_count ?? 1,
                    'archivedAt' => $canvas->archived_at?->toISOString(),
                    'createdAt' => $canvas->created_at?->toISOString(),
                    'canUpdate' => $user ? Gate::forUser($user)->allows('update', $canvas) : false,
                    'canArchive' => $user ? Gate::forUser($user)->allows('archive', $canvas) : false,
                    'canRestore' => $user ? Gate::forUser($user)->allows('restore', $canvas) : false,
                    'canDelete' => $user ? Gate::forUser($user)->allows('delete', $canvas) : false,
                    'createdBy' => $canvas->creator?->name,
                    'guestAccessMode' => $canvas->guest_access_mode,
                    'isPrivate' => (bool) $canvas->is_private,
                    'guestCommentingEnabled' => $canvas->guest_commenting_enabled,
                    'feedbackDeadlineAt' => $canvas->feedback_deadline_at?->toISOString(),
                    'viewers' => $viewers,
                ];
            })->all();
    }
}
