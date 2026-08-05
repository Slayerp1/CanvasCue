<?php

use App\Models\Canvas;
use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;

function createCanvasLifecycleProject(string $role = WorkspaceMember::ROLE_OWNER): array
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

    $project = Project::factory()->create([
        'workspace_id' => $workspace->id,
        'created_by_user_id' => $owner->id,
    ]);

    return [$workspace, $project, $user, $owner];
}

test('authorized user can archive and restore a canvas', function () {
    [$workspace, $project, $owner] = createCanvasLifecycleProject();
    $canvas = Canvas::factory()->create([
        'workspace_id' => $workspace->id,
        'project_id' => $project->id,
        'created_by_user_id' => $owner->id,
        'status' => Canvas::STATUS_ACTIVE,
    ]);

    $this
        ->actingAs($owner)
        ->from(route('dashboard'))
        ->post(route('canvases.archive', $canvas->public_id))
        ->assertRedirect(route('dashboard'));

    expect($canvas->refresh()->archived_at)->not->toBeNull()
        ->and($canvas->status)->toBe(Canvas::STATUS_ARCHIVED);

    $this
        ->actingAs($owner)
        ->post(route('canvases.restore', $canvas->public_id))
        ->assertRedirect(route('dashboard'));

    expect($canvas->refresh()->archived_at)->toBeNull()
        ->and($canvas->status)->toBe(Canvas::STATUS_ACTIVE);
});

test('reviewer and outsider cannot archive canvas', function () {
    [$workspace, $project, $reviewer, $owner] = createCanvasLifecycleProject(WorkspaceMember::ROLE_MEMBER);
    $outsider = createOutsider();
    $canvas = Canvas::factory()->create([
        'workspace_id' => $workspace->id,
        'project_id' => $project->id,
        'created_by_user_id' => $owner->id,
    ]);

    $this
        ->actingAs($reviewer)
        ->post(route('canvases.archive', $canvas->public_id))
        ->assertForbidden();

    $this
        ->actingAs($outsider)
        ->post(route('canvases.archive', $canvas->public_id))
        ->assertForbidden();
});

test('archived canvas cannot be archived again and active canvas cannot be restored', function () {
    [$workspace, $project, $owner] = createCanvasLifecycleProject();
    $activeCanvas = Canvas::factory()->create([
        'workspace_id' => $workspace->id,
        'project_id' => $project->id,
        'created_by_user_id' => $owner->id,
        'archived_at' => null,
    ]);
    $archivedCanvas = Canvas::factory()->create([
        'workspace_id' => $workspace->id,
        'project_id' => $project->id,
        'created_by_user_id' => $owner->id,
        'status' => Canvas::STATUS_ARCHIVED,
        'archived_at' => now(),
    ]);

    $this
        ->actingAs($owner)
        ->post(route('canvases.restore', $activeCanvas->public_id))
        ->assertForbidden();

    $this
        ->actingAs($owner)
        ->post(route('canvases.archive', $archivedCanvas->public_id))
        ->assertForbidden();
});
