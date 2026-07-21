<?php

use App\Models\Canvas;
use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use Illuminate\Support\Facades\Gate;

function createCanvasWorkspace(string $role = WorkspaceMember::ROLE_OWNER): array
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

test('workspace owner can manage project canvases', function () {
    [$workspace, $project, $owner] = createCanvasWorkspace();
    $canvas = Canvas::factory()->create([
        'workspace_id' => $workspace->id,
        'project_id' => $project->id,
        'created_by_user_id' => $owner->id,
    ]);

    expect(Gate::forUser($owner)->allows('viewAny', [Canvas::class, $project]))->toBeTrue()
        ->and(Gate::forUser($owner)->allows('view', $canvas))->toBeTrue()
        ->and(Gate::forUser($owner)->allows('create', [Canvas::class, $project]))->toBeTrue()
        ->and(Gate::forUser($owner)->allows('update', $canvas))->toBeTrue()
        ->and(Gate::forUser($owner)->allows('archive', $canvas))->toBeTrue()
        ->and(Gate::forUser($owner)->allows('restore', $canvas))->toBeFalse();
});

test('member can create and manage canvases only in own manageable project', function () {
    [$workspace, $ownerProject, $member, $owner] = createCanvasWorkspace(WorkspaceMember::ROLE_MEMBER);
    $memberProject = Project::factory()->create([
        'workspace_id' => $workspace->id,
        'created_by_user_id' => $member->id,
    ]);
    $memberCanvas = Canvas::factory()->create([
        'workspace_id' => $workspace->id,
        'project_id' => $memberProject->id,
        'created_by_user_id' => $member->id,
    ]);
    $ownerCanvas = Canvas::factory()->create([
        'workspace_id' => $workspace->id,
        'project_id' => $ownerProject->id,
        'created_by_user_id' => $owner->id,
    ]);

    expect(Gate::forUser($member)->allows('view', $ownerCanvas))->toBeTrue()
        ->and(Gate::forUser($member)->allows('create', [Canvas::class, $memberProject]))->toBeTrue()
        ->and(Gate::forUser($member)->allows('update', $memberCanvas))->toBeTrue()
        ->and(Gate::forUser($member)->allows('create', [Canvas::class, $ownerProject]))->toBeFalse()
        ->and(Gate::forUser($member)->allows('update', $ownerCanvas))->toBeFalse();
});

test('reviewer can view but cannot create or manage canvases', function () {
    [$workspace, $project, $reviewer, $owner] = createCanvasWorkspace(WorkspaceMember::ROLE_REVIEWER);
    $canvas = Canvas::factory()->create([
        'workspace_id' => $workspace->id,
        'project_id' => $project->id,
        'created_by_user_id' => $owner->id,
    ]);

    expect(Gate::forUser($reviewer)->allows('viewAny', [Canvas::class, $project]))->toBeTrue()
        ->and(Gate::forUser($reviewer)->allows('view', $canvas))->toBeTrue()
        ->and(Gate::forUser($reviewer)->allows('create', [Canvas::class, $project]))->toBeFalse()
        ->and(Gate::forUser($reviewer)->allows('update', $canvas))->toBeFalse()
        ->and(Gate::forUser($reviewer)->allows('archive', $canvas))->toBeFalse();
});

test('outsider cannot access another workspace canvases', function () {
    [$workspace, $project, $owner] = createCanvasWorkspace();
    $outsider = User::factory()->create();
    $canvas = Canvas::factory()->create([
        'workspace_id' => $workspace->id,
        'project_id' => $project->id,
        'created_by_user_id' => $owner->id,
    ]);

    expect(Gate::forUser($outsider)->allows('viewAny', [Canvas::class, $project]))->toBeFalse()
        ->and(Gate::forUser($outsider)->allows('view', $canvas))->toBeFalse()
        ->and(Gate::forUser($outsider)->allows('create', [Canvas::class, $project]))->toBeFalse()
        ->and(Gate::forUser($outsider)->allows('update', $canvas))->toBeFalse()
        ->and(Gate::forUser($outsider)->allows('archive', $canvas))->toBeFalse()
        ->and(Gate::forUser($outsider)->allows('restore', $canvas))->toBeFalse();
});

test('archived canvas can be restored but not updated or archived again', function () {
    [$workspace, $project, $owner] = createCanvasWorkspace();
    $canvas = Canvas::factory()->create([
        'workspace_id' => $workspace->id,
        'project_id' => $project->id,
        'created_by_user_id' => $owner->id,
        'archived_at' => now(),
    ]);

    expect(Gate::forUser($owner)->allows('view', $canvas))->toBeTrue()
        ->and(Gate::forUser($owner)->allows('update', $canvas))->toBeFalse()
        ->and(Gate::forUser($owner)->allows('archive', $canvas))->toBeFalse()
        ->and(Gate::forUser($owner)->allows('restore', $canvas))->toBeTrue();
});

test('canvases cannot be created or restored under archived projects', function () {
    [$workspace, $project, $owner] = createCanvasWorkspace();
    $project->forceFill(['archived_at' => now()])->save();
    $canvas = Canvas::factory()->create([
        'workspace_id' => $workspace->id,
        'project_id' => $project->id,
        'created_by_user_id' => $owner->id,
        'archived_at' => now(),
    ]);

    expect(Gate::forUser($owner)->allows('create', [Canvas::class, $project]))->toBeFalse()
        ->and(Gate::forUser($owner)->allows('restore', $canvas))->toBeFalse();
});
