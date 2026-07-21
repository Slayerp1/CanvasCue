<?php

use App\Models\Canvas;
use App\Models\Project;
use App\Models\Workspace;
use App\Models\WorkspaceMember;

test('outsiders cannot access another workspaces projects or canvases', function () {
    // Workspace A
    $ownerA = createOutsider();
    $workspaceA = $ownerA->workspaceMemberships()->first()->workspace;
    $projectA = Project::factory()->create([
        'workspace_id' => $workspaceA->id,
        'created_by_user_id' => $ownerA->id,
    ]);
    $canvasA = Canvas::factory()->create([
        'workspace_id' => $workspaceA->id,
        'project_id' => $projectA->id,
        'created_by_user_id' => $ownerA->id,
        'status' => Canvas::STATUS_ACTIVE,
    ]);

    // Workspace B (Outsider)
    $outsider = createOutsider();

    // Outsider tries to access Workspace A's project
    $this
        ->actingAs($outsider)
        ->get(route('projects.show', $projectA->public_id))
        ->assertForbidden();

    $this
        ->actingAs($outsider)
        ->patch(route('projects.update', $projectA->public_id), ['name' => 'Hacked Project'])
        ->assertForbidden();

    // Outsider tries to access Workspace A's canvas
    $this
        ->actingAs($outsider)
        ->get(route('canvases.show', $canvasA->public_id))
        ->assertForbidden();

    $this
        ->actingAs($outsider)
        ->get(route('canvases.review', $canvasA->public_id))
        ->assertForbidden();

    $this
        ->actingAs($outsider)
        ->post(route('canvases.archive', $canvasA->public_id))
        ->assertForbidden();
});

test('members cannot manage another workspaces members', function () {
    // Workspace A
    $ownerA = createOutsider();
    $workspaceA = $ownerA->workspaceMemberships()->first()->workspace;

    // Workspace B (Outsider)
    $outsider = createOutsider();

    // Outsider tries to invite someone to Workspace A
    $this
        ->actingAs($outsider)
        ->post(route('workspaces.invitations.store', $workspaceA->public_id), [
            'email' => 'hacked@example.com',
            'role' => WorkspaceMember::ROLE_MEMBER,
        ])
        ->assertForbidden();
});
