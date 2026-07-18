<?php

use App\Domain\Canvases\Services\WebsiteUrlSafety;
use App\Models\Canvas;
use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;

function bindCanvasUrlSafety(array $ips = ['example.com' => ['93.184.216.34']]): void
{
    app()->instance(WebsiteUrlSafety::class, new WebsiteUrlSafety(fn (string $host): array => $ips[$host] ?? []));
}

function createCanvasCreationProject(string $role = WorkspaceMember::ROLE_OWNER, ?User $projectCreator = null): array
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

    $creator = $projectCreator ?? $owner;
    $project = Project::factory()->create([
        'workspace_id' => $workspace->id,
        'created_by_user_id' => $creator->id,
    ]);

    return [$workspace, $project, $user, $owner];
}

test('authorized user can create a safe website canvas', function () {
    bindCanvasUrlSafety();
    [$workspace, $project, $owner] = createCanvasCreationProject();

    $this
        ->actingAs($owner)
        ->post(route('projects.canvases.store', $project->public_id), [
            'title' => 'Homepage Review',
            'source_url' => ' HTTPS://Example.com ',
        ])
        ->assertRedirect(route('dashboard'));

    $this->assertDatabaseHas('canvases', [
        'workspace_id' => $workspace->id,
        'project_id' => $project->id,
        'created_by_user_id' => $owner->id,
        'title' => 'Homepage Review',
        'source_url' => 'HTTPS://Example.com',
        'normalized_url' => 'https://example.com/',
        'status' => Canvas::STATUS_ACTIVE,
    ]);
});

test('canvas title defaults to safe url host', function () {
    bindCanvasUrlSafety();
    [, $project, $owner] = createCanvasCreationProject();

    $this
        ->actingAs($owner)
        ->post(route('projects.canvases.store', $project->public_id), [
            'source_url' => 'https://example.com/docs',
        ])
        ->assertRedirect(route('dashboard'));

    $this->assertDatabaseHas('canvases', [
        'project_id' => $project->id,
        'title' => 'example.com',
        'normalized_url' => 'https://example.com/docs',
    ]);
});

test('unsafe website url is rejected', function () {
    bindCanvasUrlSafety(['internal.test' => ['10.0.0.5']]);
    [, $project, $owner] = createCanvasCreationProject();

    $this
        ->actingAs($owner)
        ->from(route('dashboard'))
        ->post(route('projects.canvases.store', $project->public_id), [
            'source_url' => 'https://internal.test',
        ])
        ->assertRedirect(route('dashboard'))
        ->assertSessionHasErrors(['source_url']);

    $this->assertDatabaseMissing('canvases', [
        'project_id' => $project->id,
        'source_url' => 'https://internal.test',
    ]);
});

test('reviewer cannot create a canvas', function () {
    bindCanvasUrlSafety();
    [, $project, $reviewer] = createCanvasCreationProject(WorkspaceMember::ROLE_REVIEWER);

    $this
        ->actingAs($reviewer)
        ->post(route('projects.canvases.store', $project->public_id), [
            'source_url' => 'https://example.com',
        ])
        ->assertForbidden();
});

test('outsider cannot create a canvas in another workspace project', function () {
    bindCanvasUrlSafety();
    [, $project] = createCanvasCreationProject();
    $outsider = User::factory()->create();

    $this
        ->actingAs($outsider)
        ->post(route('projects.canvases.store', $project->public_id), [
            'source_url' => 'https://example.com',
        ])
        ->assertForbidden();
});

test('canvas cannot be created in archived project', function () {
    bindCanvasUrlSafety();
    [, $project, $owner] = createCanvasCreationProject();
    $project->forceFill(['archived_at' => now()])->save();

    $this
        ->actingAs($owner)
        ->post(route('projects.canvases.store', $project->public_id), [
            'source_url' => 'https://example.com',
        ])
        ->assertForbidden();
});
