<?php

namespace App\Http\Middleware;

use App\Models\Project;
use App\Models\Workspace;
use Illuminate\Foundation\Inspiring;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        [$message, $author] = str(Inspiring::quotes()->random())->explode('-');

        $user = $request->user();
        if (! $user) {
            return array_merge(parent::share($request), [
                'name' => config('app.name'),
                'quote' => ['message' => trim($message), 'author' => trim($author)],
                'auth' => [
                    'user' => null,
                    'workspaces' => [],
                ],
                'currentWorkspace' => null,
                'projects' => [],
                'unreadNotificationCount' => 0,
                'flash' => [
                    'success' => $request->session()->get('success'),
                    'error' => $request->session()->get('error'),
                    'info' => $request->session()->get('info'),
                    'createdThreadId' => $request->session()->get('created_thread_id'),
                ],
            ]);
        }

        $memberships = $user->workspaceMemberships()->with('workspace:id,public_id,name,slug')->get();
        if ($memberships->isEmpty()) {
            return array_merge(parent::share($request), [
                'name' => config('app.name'),
                'quote' => ['message' => trim($message), 'author' => trim($author)],
                'auth' => [
                    'user' => $user,
                    'workspaces' => [],
                ],
                'currentWorkspace' => null,
                'projects' => [],
                'unreadNotificationCount' => $user->unreadNotifications()->count(),
                'flash' => [
                    'success' => $request->session()->get('success'),
                    'error' => $request->session()->get('error'),
                    'info' => $request->session()->get('info'),
                    'createdThreadId' => $request->session()->get('created_thread_id'),
                ],
            ]);
        }

        $workspaces = $memberships
            ->filter(fn ($m) => $m->workspace !== null)
            ->map(fn ($m) => [
                'id' => $m->workspace->public_id,
                'name' => $m->workspace->name,
                'slug' => $m->workspace->slug,
                'role' => $m->role,
            ])->values()->toArray();

        return array_merge(parent::share($request), [
            'name' => config('app.name'),
            'quote' => ['message' => trim($message), 'author' => trim($author)],
            'auth' => [
                'user' => $request->user(),
                'workspaces' => $workspaces,
            ],
            'currentWorkspace' => fn () => $this->currentWorkspace($request),
            'projects' => fn () => $this->currentWorkspaceProjects($request),
            'unreadNotificationCount' => fn () => $request->user()
                ? $request->user()->unreadNotifications()->count()
                : 0,
            'flash' => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
                'info' => $request->session()->get('info'),
                'createdThreadId' => $request->session()->get('created_thread_id'),
            ],
        ]);
    }

    /**
     * @return array<int, array{id: string, name: string, description: string|null, color: string|null, visibility: string, archivedAt: string|null, createdAt: string|null, canvasCount: int}>
     */
    private function currentWorkspaceProjects(Request $request): array
    {
        $workspaceData = $this->currentWorkspace($request);
        if (! $workspaceData) {
            return [];
        }

        $workspace = Workspace::where('public_id', $workspaceData['id'])->first();
        if (! $workspace) {
            return [];
        }

        $user = $request->user();
        if (! $user) {
            return [];
        }

        $projects = $workspace->projects()
            ->withCount(['canvases' => fn ($query) => $query->visibleTo($user)])
            ->latest()
            ->get(['id', 'public_id', 'workspace_id', 'parent_project_id', 'created_by_user_id', 'name', 'description', 'color', 'visibility', 'archived_at', 'created_at'])
            ->filter(fn (Project $project) => Gate::forUser($user)->allows('view', $project));
        // Parent links use public ids, and only point at projects this user can see.
        $publicIds = $projects->pluck('public_id', 'id');

        return $projects
            ->map(fn (Project $project): array => [
                'id' => $project->public_id,
                'parentId' => $project->parent_project_id !== null ? ($publicIds[$project->parent_project_id] ?? null) : null,
                'name' => $project->name,
                'description' => $project->description,
                'color' => $project->color,
                'visibility' => $project->visibility,
                'archivedAt' => $project->archived_at?->toISOString(),
                'createdAt' => $project->created_at?->toISOString(),
                'canvasCount' => $project->canvases_count,
            ])
            ->values()
            ->all();
    }

    /**
     * @return array{id: string, name: string, slug: string, role: string}|null
     */
    private function currentWorkspace(Request $request): ?array
    {
        $activeId = $request->session()->get('active_workspace_id');
        $query = $request->user()?->workspaceMemberships()->with('workspace:id,public_id,name,slug');

        if ($activeId) {
            $membership = clone $query;
            $membership = $membership->where('workspace_id', $activeId)->first();
        } else {
            $membership = $query?->oldest('workspace_members.id')->first();
        }

        if ($membership === null || $membership->workspace === null) {
            return null;
        }

        return [
            'id' => $membership->workspace->public_id,
            'name' => $membership->workspace->name,
            'slug' => $membership->workspace->slug,
            'role' => $membership->role,
        ];
    }
}
