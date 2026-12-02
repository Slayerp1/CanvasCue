<?php

use App\Models\Activity;
use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;

function createProjectLifecycleWorkspace(string $role = WorkspaceMember::ROLE_OWNER): array
{
    $owner = User::factory()->create();
    $user = $role === WorkspaceMember::ROLE_OWNER ? $owner : User::factory()->create();
    $workspace = Workspace::factory()->create(['owner_user_id' => $owner->id]);

    $workspace->members()->create([
        'user_id' => $owner->id,
        'role' => WorkspaceMember::ROLE_OWNER,
        'joined_at' => now(),
    ]);

    if ($user->isNot($owner)) {
        $workspace->members()->create([
            'user_id' => $user->id,
            'role' => $role,
            'joined_at' => now(),
        ]);
    }

    return [$workspace, $user, $owner];
}

test('authorized user can update a project', function () {
    [$workspace, $owner] = createProjectLifecycleWorkspace();
    $project = Project::factory()->create([
        'workspace_id' => $workspace->id,
        'created_by_user_id' => $owner->id,
        'name' => 'Old Name',
    ]);

    $this
        ->actingAs($owner)
        ->patch(route('projects.update', $project->public_id), [
            'name' => 'Updated Name',
            'description' => 'Updated description',
            'color' => '#111827',
        ])
        ->assertRedirect(route('dashboard'));

    $this->assertDatabaseHas('projects', [
        'id' => $project->id,
        'name' => 'Updated Name',
        'description' => 'Updated description',
        'color' => '#111827',
    ]);
});

test('authorized user can restrict an existing project and sync members', function () {
    [$workspace, $owner] = createProjectLifecycleWorkspace();
    $member = User::factory()->create();
    $workspace->members()->create([
        'user_id' => $member->id,
        'role' => WorkspaceMember::ROLE_MEMBER,
        'joined_at' => now(),
    ]);

    $project = Project::factory()->create([
        'workspace_id' => $workspace->id,
        'created_by_user_id' => $owner->id,
        'name' => 'Open Project',
        'visibility' => Project::VISIBILITY_WORKSPACE,
    ]);

    $this
        ->actingAs($owner)
        ->patch(route('projects.update', $project->public_id), [
            'name' => 'Restricted Project',
            'visibility' => Project::VISIBILITY_RESTRICTED,
            'member_ids' => [$member->public_id],
        ])
        ->assertRedirect(route('dashboard'));

    expect($project->refresh()->visibility)->toBe(Project::VISIBILITY_RESTRICTED);
    expect($project->members()->count())->toBe(2);
    expect($project->members()->where('user_id', $owner->id)->exists())->toBeTrue();
    expect($project->members()->where('user_id', $member->id)->exists())->toBeTrue();

    // Now switch it back to workspace
    $this
        ->actingAs($owner)
        ->patch(route('projects.update', $project->public_id), [
            'name' => 'Restricted Project',
            'visibility' => Project::VISIBILITY_WORKSPACE,
        ])
        ->assertRedirect(route('dashboard'));

    expect($project->refresh()->visibility)->toBe(Project::VISIBILITY_WORKSPACE);
    expect($project->members()->count())->toBe(0);
});

test('authorized user can archive and restore a project', function () {
    [$workspace, $owner] = createProjectLifecycleWorkspace();
    $project = Project::factory()->create([
        'workspace_id' => $workspace->id,
        'created_by_user_id' => $owner->id,
    ]);

    $this
        ->actingAs($owner)
        ->from(route('dashboard'))
        ->post(route('projects.archive', $project->public_id))
        ->assertRedirect(route('dashboard'));

    expect($project->refresh()->archived_at)->not->toBeNull();

    $this
        ->actingAs($owner)
        ->from(route('dashboard'))
        ->post(route('projects.restore', $project->public_id))
        ->assertRedirect(route('dashboard'));

    expect($project->refresh()->archived_at)->toBeNull();
});

test('member cannot update or archive another members project', function () {
    [$workspace, $member, $owner] = createProjectLifecycleWorkspace(WorkspaceMember::ROLE_MEMBER);
    $project = Project::factory()->create([
        'workspace_id' => $workspace->id,
        'created_by_user_id' => $owner->id,
    ]);

    $this
        ->actingAs($member)
        ->patch(route('projects.update', $project->public_id), [
            'name' => 'Blocked Update',
        ])
        ->assertForbidden();

    $this
        ->actingAs($member)
        ->post(route('projects.archive', $project->public_id))
        ->assertForbidden();
});

test('reviewer and outsider cannot mutate project lifecycle', function () {
    [$workspace, $reviewer, $owner] = createProjectLifecycleWorkspace(WorkspaceMember::ROLE_MEMBER);
    $outsider = createOutsider();
    $project = Project::factory()->create([
        'workspace_id' => $workspace->id,
        'created_by_user_id' => $owner->id,
    ]);

    $this
        ->actingAs($reviewer)
        ->patch(route('projects.update', $project->public_id), [
            'name' => 'Reviewer Update',
        ])
        ->assertForbidden();

    $this
        ->actingAs($outsider)
        ->post(route('projects.archive', $project->public_id))
        ->assertForbidden();
});

test('archived project can be updated', function () {
    [$workspace, $owner] = createProjectLifecycleWorkspace();
    $project = Project::factory()->create([
        'workspace_id' => $workspace->id,
        'created_by_user_id' => $owner->id,
        'archived_at' => now(),
    ]);

    $this
        ->actingAs($owner)
        ->patch(route('projects.update', $project->public_id), [
            'name' => 'Updated Archived Name',
        ])
        ->assertRedirect(route('dashboard'));

    expect($project->refresh()->name)->toBe('Updated Archived Name');
});

test('authorized user can delete a project', function () {
    [$workspace, $owner] = createProjectLifecycleWorkspace();
    $project = Project::factory()->create([
        'workspace_id' => $workspace->id,
        'created_by_user_id' => $owner->id,
    ]);

    $this
        ->actingAs($owner)
        ->delete(route('projects.destroy', $project->public_id))
        ->assertRedirect(route('dashboard'));

    $this->assertSoftDeleted($project);
});

test('outsider cannot delete a project', function () {
    [$workspace, $user, $owner] = createProjectLifecycleWorkspace();
    $outsider = createOutsider();
    $project = Project::factory()->create([
        'workspace_id' => $workspace->id,
        'created_by_user_id' => $owner->id,
    ]);

    $this
        ->actingAs($outsider)
        ->delete(route('projects.destroy', $project->public_id))
        ->assertForbidden();

    $this->assertDatabaseHas('projects', [
        'id' => $project->id,
    ]);
});

test('deleting a project with canvases deletes them too and records who did it', function () {
    [$workspace, $project, $canvas, , $owner] = createCommentableCanvas();

    $this->actingAs($owner)
        ->delete(route('projects.destroy', $project->public_id))
        ->assertRedirect();

    expect($project->fresh()->trashed())->toBeTrue()
        ->and($canvas->fresh()->trashed())->toBeTrue()
        ->and(Activity::query()->where('workspace_id', $workspace->id)->where('event_type', 'canvas.deleted')->count())->toBe(1);
});
