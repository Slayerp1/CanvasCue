<?php

use App\Models\Canvas;
use App\Models\CommentThread;
use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use App\Notifications\CommentThreadActivityNotification;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

test('guests are redirected to the login page', function () {
    $this->get('/dashboard')->assertRedirect('/login');
});

test('authenticated users can visit the dashboard', function () {
    $this->actingAs($user = createOutsider());

    $this->get('/dashboard')->assertOk();
});

test('dashboard receives current workspace data', function () {
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create([
        'owner_user_id' => $user->id,
        'name' => 'Acme Reviews',
        'slug' => 'acme-reviews',
    ]);
    $workspace->members()->create([
        'user_id' => $user->id,
        'role' => WorkspaceMember::ROLE_OWNER,
        'joined_at' => now(),
    ]);

    $this
        ->actingAs($user)
        ->get('/dashboard')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('currentWorkspace.name', 'Acme Reviews')
            ->where('currentWorkspace.slug', 'acme-reviews')
            ->where('currentWorkspace.role', WorkspaceMember::ROLE_OWNER)
        );
});

test('dashboard receives current workspace projects', function () {
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create([
        'owner_user_id' => $user->id,
        'name' => 'Acme Reviews',
        'slug' => 'acme-reviews',
    ]);
    $workspace->members()->create([
        'user_id' => $user->id,
        'role' => WorkspaceMember::ROLE_OWNER,
        'joined_at' => now(),
    ]);
    Project::factory()->create([
        'workspace_id' => $workspace->id,
        'created_by_user_id' => $user->id,
        'name' => 'Marketing Site',
    ]);

    $this
        ->actingAs($user)
        ->get('/dashboard')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('projectCount', 1)
            ->where('canCreateProjects', true)
            ->where('projects.0.name', 'Marketing Site')
        );
});

test('dashboard receives current workspace canvas counts and project canvases', function () {
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['owner_user_id' => $user->id]);
    $workspace->members()->create([
        'user_id' => $user->id,
        'role' => WorkspaceMember::ROLE_OWNER,
        'joined_at' => now(),
    ]);
    $project = Project::factory()->create([
        'workspace_id' => $workspace->id,
        'created_by_user_id' => $user->id,
        'name' => 'Marketing Site',
    ]);
    Canvas::factory()->create([
        'workspace_id' => $workspace->id,
        'project_id' => $project->id,
        'created_by_user_id' => $user->id,
        'title' => 'Homepage Review',
        'normalized_url' => 'https://example.com/',
    ]);

    $this
        ->actingAs($user)
        ->get('/dashboard')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('canvasCount', 1)
            ->where('projects.0.canvasCount', 1)
            ->where('projects.0.canCreateCanvas', true)
            ->where('projects.0.canvases.0.title', 'Homepage Review')
            ->where('projects.0.canvases.0.normalizedUrl', 'https://example.com/')
        );
});

test('dashboard filters active and archived canvases', function () {
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['owner_user_id' => $user->id]);
    $workspace->members()->create([
        'user_id' => $user->id,
        'role' => WorkspaceMember::ROLE_OWNER,
        'joined_at' => now(),
    ]);
    $project = Project::factory()->create([
        'workspace_id' => $workspace->id,
        'created_by_user_id' => $user->id,
    ]);
    Canvas::factory()->create([
        'workspace_id' => $workspace->id,
        'project_id' => $project->id,
        'created_by_user_id' => $user->id,
        'title' => 'Active Canvas',
        'status' => Canvas::STATUS_ACTIVE,
        'archived_at' => null,
    ]);
    Canvas::factory()->create([
        'workspace_id' => $workspace->id,
        'project_id' => $project->id,
        'created_by_user_id' => $user->id,
        'title' => 'Archived Canvas',
        'status' => Canvas::STATUS_ARCHIVED,
        'archived_at' => now(),
    ]);

    $this
        ->actingAs($user)
        ->get(route('dashboard'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('canvasFilter', 'active')
            ->where('projects.0.canvases.0.title', 'Active Canvas')
            ->missing('projects.0.canvases.1')
        );

    $this
        ->actingAs($user)
        ->get(route('dashboard', ['canvas_filter' => 'archived']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('canvasFilter', 'archived')
            ->where('projects.0.canvases.0.title', 'Archived Canvas')
            ->missing('projects.0.canvases.1')
        );
});

test('canvas cards show comment, status and the viewer\'s unread counts', function () {
    [$workspace, , $canvas, , $owner] = createCommentableCanvas();
    $someoneElse = User::factory()->create();
    $make = fn (string $status) => CommentThread::factory()->create([
        'workspace_id' => $workspace->id,
        'project_id' => $canvas->project_id,
        'canvas_id' => $canvas->id,
        'created_by_user_id' => $owner->id,
        'status' => $status,
    ]);
    $make('open');
    $make('open');
    $thread = $make('resolved');
    $notify = fn (User $user, string $canvasId) => $user->notifications()->create([
        'id' => (string) Str::uuid(),
        'type' => CommentThreadActivityNotification::class,
        'data' => ['canvas_public_id' => $canvasId, 'thread_public_id' => $thread->public_id],
    ]);
    DatabaseNotification::query()->delete(); // start from a known state
    $notify($owner, $canvas->public_id);
    $notify($owner, $canvas->public_id);
    $notify($someoneElse, $canvas->public_id); // someone else's: not counted for the owner
    $owner->notifications()->first()->markAsRead();
    $notify($owner, $canvas->public_id);

    $this->actingAs($owner)->get('/dashboard')->assertInertia(function (AssertableInertia $page) use ($canvas) {
        $card = collect($page->toArray()['props']['projects'])->flatMap(fn ($project) => $project['canvases'])
            ->merge($page->toArray()['props']['unassignedCanvases'])
            ->firstWhere('id', $canvas->public_id);

        expect($card['commentsCount'])->toBe(3)
            ->and($card['statuses'])->toBe(['active' => 2, 'inProgress' => 0, 'inReview' => 0, 'resolved' => 1])
            ->and($card['unreadCount'])->toBe(2);
    });
});

test('archive ignores type and date filters, which it does not show', function () {
    [, , $canvas, , $owner] = createCommentableCanvas();
    $canvas->forceFill(['archived_at' => now(), 'created_at' => now()->subYear()])->save();

    $this->actingAs($owner)
        ->get('/dashboard?canvas_filter=archived&canvas_type=pdf&created=7d')
        ->assertInertia(function (AssertableInertia $page) use ($canvas) {
            $props = $page->toArray()['props'];
            $listed = collect($props['projects'])->flatMap(fn ($project) => $project['canvases'])->merge($props['unassignedCanvases']);

            expect($props['canvasTypeFilter'])->toBe('all')
                ->and($props['createdFilter'])->toBe('any')
                ->and($listed->pluck('id'))->toContain($canvas->public_id);
        });
});
