<?php

use App\Models\Canvas;
use App\Models\Comment;
use App\Models\CommentThread;
use App\Models\Project;

test('outsider cannot search in another workspace', function () {
    $ownerA = createOutsider();
    $workspaceA = $ownerA->workspaceMemberships()->first()->workspace;

    $outsider = createOutsider();

    $this
        ->actingAs($outsider)
        ->getJson(route('workspaces.search', ['workspace' => $workspaceA->public_id, 'q' => 'test']))
        ->assertForbidden();
});

test('workspace search requires minimum query length', function () {
    $owner = createOutsider();
    $workspace = $owner->workspaceMemberships()->first()->workspace;

    $response = $this
        ->actingAs($owner)
        ->getJson(route('workspaces.search', ['workspace' => $workspace->public_id, 'q' => 'a']))
        ->assertOk()
        ->json();

    expect($response['projects'])->toBeEmpty()
        ->and($response['canvases'])->toBeEmpty()
        ->and($response['comment_threads'])->toBeEmpty();
});

test('workspace search returns matching projects', function () {
    $owner = createOutsider();
    $workspace = $owner->workspaceMemberships()->first()->workspace;

    $project = Project::factory()->create([
        'workspace_id' => $workspace->id,
        'created_by_user_id' => $owner->id,
        'name' => 'Marketing Campaign 2026',
    ]);

    Project::factory()->create([
        'workspace_id' => $workspace->id,
        'created_by_user_id' => $owner->id,
        'name' => 'Unrelated Stuff',
    ]);

    $response = $this
        ->actingAs($owner)
        ->getJson(route('workspaces.search', ['workspace' => $workspace->public_id, 'q' => 'Campaign']))
        ->assertOk()
        ->json();

    expect($response['projects'])->toHaveCount(1)
        ->and($response['projects'][0]['id'])->toBe($project->public_id)
        ->and($response['projects'][0]['name'])->toBe('Marketing Campaign 2026')
        ->and($response['projects'][0]['type'])->toBe('project');
});

test('workspace search returns matching canvases', function () {
    $owner = createOutsider();
    $workspace = $owner->workspaceMemberships()->first()->workspace;

    $canvas = Canvas::factory()->create([
        'workspace_id' => $workspace->id,
        'created_by_user_id' => $owner->id,
        'title' => 'Landing Page V2',
    ]);

    Canvas::factory()->create([
        'workspace_id' => $workspace->id,
        'created_by_user_id' => $owner->id,
        'title' => 'Unrelated Design',
    ]);

    $response = $this
        ->actingAs($owner)
        ->getJson(route('workspaces.search', ['workspace' => $workspace->public_id, 'q' => 'Landing']))
        ->assertOk()
        ->json();

    expect($response['canvases'])->toHaveCount(1)
        ->and($response['canvases'][0]['id'])->toBe($canvas->public_id)
        ->and($response['canvases'][0]['title'])->toBe('Landing Page V2')
        ->and($response['canvases'][0]['type'])->toBe('canvas');
});

test('workspace search returns matching comment threads', function () {
    $owner = createOutsider();
    $workspace = $owner->workspaceMemberships()->first()->workspace;

    $canvas = Canvas::factory()->create([
        'workspace_id' => $workspace->id,
        'created_by_user_id' => $owner->id,
        'title' => 'My Canvas',
    ]);

    $thread = CommentThread::factory()->create([
        'workspace_id' => $workspace->id,
        'canvas_id' => $canvas->id,
        'created_by_user_id' => $owner->id,
    ]);

    Comment::factory()->create([
        'comment_thread_id' => $thread->id,
        'author_user_id' => $owner->id,
        'body' => 'Make the logo bigger please.',
    ]);

    $response = $this
        ->actingAs($owner)
        ->getJson(route('workspaces.search', ['workspace' => $workspace->public_id, 'q' => 'logo bigger']))
        ->assertOk()
        ->json();

    expect($response['comment_threads'])->toHaveCount(1)
        ->and($response['comment_threads'][0]['id'])->toBe($thread->public_id)
        ->and($response['comment_threads'][0]['type'])->toBe('thread')
        ->and($response['comment_threads'][0]['canvas_title'])->toBe('My Canvas');
});

test('workspace search scopes results strictly to tenant', function () {
    // Workspace A
    $ownerA = createOutsider();
    $workspaceA = $ownerA->workspaceMemberships()->first()->workspace;

    $projectA = Project::factory()->create([
        'workspace_id' => $workspaceA->id,
        'created_by_user_id' => $ownerA->id,
        'name' => 'Secret Project',
    ]);

    // Workspace B
    $ownerB = createOutsider();
    $workspaceB = $ownerB->workspaceMemberships()->first()->workspace;

    $response = $this
        ->actingAs($ownerB)
        ->getJson(route('workspaces.search', ['workspace' => $workspaceB->public_id, 'q' => 'Secret']))
        ->assertOk()
        ->json();

    expect($response['projects'])->toBeEmpty();
});
