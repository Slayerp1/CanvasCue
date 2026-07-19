<?php

use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;

function createProjectCreationWorkspace(string $role = WorkspaceMember::ROLE_OWNER): array
{
    $owner = User::factory()->create();
    $user = $role === WorkspaceMember::ROLE_OWNER ? $owner : User::factory()->create();
    $workspace = Workspace::factory()->create(['owner_user_id' => $owner->id]);

    $workspace->members()->create([
        'user_id' => $user->id,
        'role' => $role,
        'joined_at' => now(),
    ]);

    if ($user->isNot($owner)) {
        $workspace->members()->create([
            'user_id' => $owner->id,
            'role' => WorkspaceMember::ROLE_OWNER,
            'joined_at' => now(),
        ]);
    }

    return [$workspace, $user];
}

test('workspace owner can create a project', function () {
    [$workspace, $owner] = createProjectCreationWorkspace();

    $this
        ->actingAs($owner)
        ->post(route('workspaces.projects.store', $workspace->public_id), [
            'name' => 'Website Redesign',
            'description' => 'Client review project',
            'color' => '#4f46e5',
        ])
        ->assertRedirect(route('dashboard'));

    $this->assertDatabaseHas('projects', [
        'workspace_id' => $workspace->id,
        'created_by_user_id' => $owner->id,
        'name' => 'Website Redesign',
        'description' => 'Client review project',
        'color' => '#4f46e5',
        'visibility' => Project::VISIBILITY_WORKSPACE,
    ]);
});

test('workspace member can create a project', function () {
    [$workspace, $member] = createProjectCreationWorkspace(WorkspaceMember::ROLE_MEMBER);

    $this
        ->actingAs($member)
        ->post(route('workspaces.projects.store', $workspace->public_id), [
            'name' => 'Landing Page',
        ])
        ->assertRedirect(route('dashboard'));

    $this->assertDatabaseHas('projects', [
        'workspace_id' => $workspace->id,
        'created_by_user_id' => $member->id,
        'name' => 'Landing Page',
    ]);
});

test('reviewer cannot create a project', function () {
    [$workspace, $reviewer] = createProjectCreationWorkspace(WorkspaceMember::ROLE_REVIEWER);

    $this
        ->actingAs($reviewer)
        ->post(route('workspaces.projects.store', $workspace->public_id), [
            'name' => 'Blocked Project',
        ])
        ->assertForbidden();

    $this->assertDatabaseMissing('projects', [
        'workspace_id' => $workspace->id,
        'name' => 'Blocked Project',
    ]);
});

test('outsider cannot create a project in another workspace', function () {
    [$workspace] = createProjectCreationWorkspace();
    $outsider = User::factory()->create();

    $this
        ->actingAs($outsider)
        ->post(route('workspaces.projects.store', $workspace->public_id), [
            'name' => 'Cross Tenant Project',
        ])
        ->assertForbidden();

    $this->assertDatabaseMissing('projects', [
        'workspace_id' => $workspace->id,
        'name' => 'Cross Tenant Project',
    ]);
});

test('project creation validates required name and unsupported visibility', function () {
    [$workspace, $owner] = createProjectCreationWorkspace();

    $this
        ->actingAs($owner)
        ->from(route('dashboard'))
        ->post(route('workspaces.projects.store', $workspace->public_id), [
            'name' => '',
            'visibility' => 'invalid-visibility',
        ])
        ->assertRedirect(route('dashboard'))
        ->assertSessionHasErrors(['name', 'visibility']);
});

test('workspace owner can create a restricted project and assign members', function () {
    [$workspace, $owner] = createProjectCreationWorkspace();
    $member = User::factory()->create();
    $workspace->members()->create([
        'user_id' => $member->id,
        'role' => WorkspaceMember::ROLE_MEMBER,
        'joined_at' => now(),
    ]);

    $this
        ->actingAs($owner)
        ->post(route('workspaces.projects.store', $workspace->public_id), [
            'name' => 'Secret Project',
            'visibility' => Project::VISIBILITY_RESTRICTED,
            'member_ids' => [$member->public_id],
        ])
        ->assertRedirect(route('dashboard'));

    $project = Project::where('name', 'Secret Project')->first();
    
    expect($project->visibility)->toBe(Project::VISIBILITY_RESTRICTED);
    expect($project->members()->count())->toBe(2); // The owner (creator) and the member
    expect($project->members()->where('user_id', $owner->id)->exists())->toBeTrue();
    expect($project->members()->where('user_id', $member->id)->exists())->toBeTrue();
});
