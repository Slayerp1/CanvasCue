<?php

use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use Illuminate\Support\Facades\Gate;

function createProjectWorkspace(): array
{
    $owner = User::factory()->create();
    $workspace = Workspace::factory()->create(['owner_user_id' => $owner->id]);

    $workspace->members()->create([
        'user_id' => $owner->id,
        'role' => WorkspaceMember::ROLE_OWNER,
        'joined_at' => now(),
    ]);

    return [$workspace, $owner];
}

function addProjectWorkspaceMember(Workspace $workspace, User $user, string $role): void
{
    $workspace->members()->create([
        'user_id' => $user->id,
        'role' => $role,
        'joined_at' => now(),
    ]);
}

test('workspace owner can manage projects', function () {
    [$workspace, $owner] = createProjectWorkspace();
    $project = Project::factory()->create([
        'workspace_id' => $workspace->id,
        'created_by_user_id' => $owner->id,
    ]);

    expect(Gate::forUser($owner)->allows('viewAny', [Project::class, $workspace]))->toBeTrue()
        ->and(Gate::forUser($owner)->allows('view', $project))->toBeTrue()
        ->and(Gate::forUser($owner)->allows('create', [Project::class, $workspace]))->toBeTrue()
        ->and(Gate::forUser($owner)->allows('update', $project))->toBeTrue()
        ->and(Gate::forUser($owner)->allows('archive', $project))->toBeTrue()
        ->and(Gate::forUser($owner)->allows('restore', $project))->toBeFalse()
        ->and(Gate::forUser($owner)->allows('delete', $project))->toBeTrue();
});

test('workspace admin can manage projects', function () {
    [$workspace, $owner] = createProjectWorkspace();
    $admin = User::factory()->create();
    addProjectWorkspaceMember($workspace, $admin, WorkspaceMember::ROLE_ADMIN);

    $project = Project::factory()->create([
        'workspace_id' => $workspace->id,
        'created_by_user_id' => $owner->id,
    ]);

    expect(Gate::forUser($admin)->allows('viewAny', [Project::class, $workspace]))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('view', $project))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('create', [Project::class, $workspace]))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('update', $project))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('archive', $project))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('restore', $project))->toBeFalse()
        ->and(Gate::forUser($admin)->allows('delete', $project))->toBeTrue();
});

test('workspace member can create and manage own projects only', function () {
    [$workspace, $owner] = createProjectWorkspace();
    $member = User::factory()->create();
    addProjectWorkspaceMember($workspace, $member, WorkspaceMember::ROLE_MEMBER);

    $ownProject = Project::factory()->create([
        'workspace_id' => $workspace->id,
        'created_by_user_id' => $member->id,
    ]);
    $otherProject = Project::factory()->create([
        'workspace_id' => $workspace->id,
        'created_by_user_id' => $owner->id,
    ]);

    expect(Gate::forUser($member)->allows('viewAny', [Project::class, $workspace]))->toBeTrue()
        ->and(Gate::forUser($member)->allows('view', $ownProject))->toBeTrue()
        ->and(Gate::forUser($member)->allows('create', [Project::class, $workspace]))->toBeTrue()
        ->and(Gate::forUser($member)->allows('update', $ownProject))->toBeTrue()
        ->and(Gate::forUser($member)->allows('archive', $ownProject))->toBeTrue()
        ->and(Gate::forUser($member)->allows('restore', $ownProject))->toBeFalse()
        ->and(Gate::forUser($member)->allows('delete', $ownProject))->toBeTrue()
        ->and(Gate::forUser($member)->allows('update', $otherProject))->toBeFalse()
        ->and(Gate::forUser($member)->allows('delete', $otherProject))->toBeFalse();
});

test('archived project can be restored but not updated or archived again', function () {
    [$workspace, $owner] = createProjectWorkspace();
    $project = Project::factory()->create([
        'workspace_id' => $workspace->id,
        'created_by_user_id' => $owner->id,
        'archived_at' => now(),
    ]);

    expect(Gate::forUser($owner)->allows('view', $project))->toBeTrue()
        ->and(Gate::forUser($owner)->allows('update', $project))->toBeFalse()
        ->and(Gate::forUser($owner)->allows('archive', $project))->toBeFalse()
        ->and(Gate::forUser($owner)->allows('restore', $project))->toBeTrue();
});

test('reviewer can view workspace projects but cannot create or manage them', function () {
    [$workspace, $owner] = createProjectWorkspace();
    $reviewer = User::factory()->create();
    addProjectWorkspaceMember($workspace, $reviewer, WorkspaceMember::ROLE_REVIEWER);

    $project = Project::factory()->create([
        'workspace_id' => $workspace->id,
        'created_by_user_id' => $owner->id,
    ]);

    expect(Gate::forUser($reviewer)->allows('viewAny', [Project::class, $workspace]))->toBeTrue()
        ->and(Gate::forUser($reviewer)->allows('view', $project))->toBeTrue()
        ->and(Gate::forUser($reviewer)->allows('create', [Project::class, $workspace]))->toBeFalse()
        ->and(Gate::forUser($reviewer)->allows('update', $project))->toBeFalse()
        ->and(Gate::forUser($reviewer)->allows('archive', $project))->toBeFalse()
        ->and(Gate::forUser($reviewer)->allows('restore', $project))->toBeFalse()
        ->and(Gate::forUser($reviewer)->allows('delete', $project))->toBeFalse();
});

test('outsider cannot access another workspace projects', function () {
    [$workspace, $owner] = createProjectWorkspace();
    $outsider = User::factory()->create();
    $project = Project::factory()->create([
        'workspace_id' => $workspace->id,
        'created_by_user_id' => $owner->id,
    ]);

    expect(Gate::forUser($outsider)->allows('viewAny', [Project::class, $workspace]))->toBeFalse()
        ->and(Gate::forUser($outsider)->allows('view', $project))->toBeFalse()
        ->and(Gate::forUser($outsider)->allows('create', [Project::class, $workspace]))->toBeFalse()
        ->and(Gate::forUser($outsider)->allows('update', $project))->toBeFalse()
        ->and(Gate::forUser($outsider)->allows('archive', $project))->toBeFalse()
        ->and(Gate::forUser($outsider)->allows('restore', $project))->toBeFalse()
        ->and(Gate::forUser($outsider)->allows('delete', $project))->toBeFalse();
});

test('workspace member cannot view restricted project if not a member', function () {
    [$workspace, $owner] = createProjectWorkspace();
    $member = User::factory()->create();
    addProjectWorkspaceMember($workspace, $member, WorkspaceMember::ROLE_MEMBER);

    $project = Project::factory()->create([
        'workspace_id' => $workspace->id,
        'created_by_user_id' => $owner->id,
        'visibility' => Project::VISIBILITY_RESTRICTED,
    ]);

    expect(Gate::forUser($member)->allows('view', $project))->toBeFalse()
        ->and(Gate::forUser($member)->allows('update', $project))->toBeFalse();
});

test('workspace member can view restricted project if a member', function () {
    [$workspace, $owner] = createProjectWorkspace();
    $member = User::factory()->create();
    addProjectWorkspaceMember($workspace, $member, WorkspaceMember::ROLE_MEMBER);

    $project = Project::factory()->create([
        'workspace_id' => $workspace->id,
        'created_by_user_id' => $owner->id,
        'visibility' => Project::VISIBILITY_RESTRICTED,
    ]);
    $project->members()->attach($member->id);

    expect(Gate::forUser($member)->allows('view', $project))->toBeTrue()
        // Member can view, but still shouldn't be able to update if they didn't create it
        ->and(Gate::forUser($member)->allows('update', $project))->toBeFalse();
});

test('owner cannot view or manage restricted project if not a member', function () {
    [$workspace, $owner] = createProjectWorkspace();
    $otherAdmin = User::factory()->create();
    addProjectWorkspaceMember($workspace, $otherAdmin, WorkspaceMember::ROLE_ADMIN);

    $project = Project::factory()->create([
        'workspace_id' => $workspace->id,
        'created_by_user_id' => $otherAdmin->id,
        'visibility' => Project::VISIBILITY_RESTRICTED,
    ]);

    expect(Gate::forUser($owner)->allows('view', $project))->toBeFalse()
        ->and(Gate::forUser($owner)->allows('update', $project))->toBeFalse();
});

test('owner can view and manage restricted project if a member', function () {
    [$workspace, $owner] = createProjectWorkspace();
    $otherAdmin = User::factory()->create();
    addProjectWorkspaceMember($workspace, $otherAdmin, WorkspaceMember::ROLE_ADMIN);

    $project = Project::factory()->create([
        'workspace_id' => $workspace->id,
        'created_by_user_id' => $otherAdmin->id,
        'visibility' => Project::VISIBILITY_RESTRICTED,
    ]);
    $project->members()->attach($owner->id);

    expect(Gate::forUser($owner)->allows('view', $project))->toBeTrue()
        ->and(Gate::forUser($owner)->allows('update', $project))->toBeTrue();
});
