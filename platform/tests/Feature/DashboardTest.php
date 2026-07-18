<?php

use App\Models\Canvas;
use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use Inertia\Testing\AssertableInertia;

test('guests are redirected to the login page', function () {
    $this->get('/dashboard')->assertRedirect('/login');
});

test('authenticated users can visit the dashboard', function () {
    $this->actingAs($user = User::factory()->create());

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
