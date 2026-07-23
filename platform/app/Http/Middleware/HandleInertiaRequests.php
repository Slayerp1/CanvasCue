<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Inspiring;
use Illuminate\Http\Request;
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

        $memberships = $request->user()?->workspaceMemberships()->with('workspace:id,public_id,name,slug')->get();
        if (! $memberships) {
            return parent::share($request);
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
            'unreadNotificationCount' => fn () => $request->user()
                ? $request->user()->unreadNotifications()->count()
                : 0,
            'flash' => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
            ],
        ]);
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
