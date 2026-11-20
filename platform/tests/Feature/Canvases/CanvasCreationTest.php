<?php

use App\Models\Canvas;
use App\Models\WorkspaceMember;

test('authorized user can create a safe website canvas', function () {
    bindCanvasUrlSafety();
    [$workspace, $project, $owner] = createCanvasCreationProject();

    $this
        ->actingAs($owner)
        ->post(route('projects.canvases.store', $project->public_id), [
            'title' => 'Homepage Review',
            'source_url' => ' HTTPS://Example.com ',
        ])
        // Created from a project page: back to that project.
        ->assertRedirect(route('projects.show', $project->public_id, false));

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
        ->assertRedirect(route('projects.show', $project->public_id, false));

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
    [, $project, $reviewer] = createCanvasCreationProject(WorkspaceMember::ROLE_MEMBER);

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
    $outsider = createOutsider();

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
