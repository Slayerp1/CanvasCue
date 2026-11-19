<?php

use App\Models\Canvas;
use App\Models\Comment;
use App\Models\CommentThread;
use App\Models\Project;
use App\Models\User;
use App\Models\WorkspaceMember;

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
        ->and($response['comment_threads'])->toBeEmpty()
        ->and($response['members'])->toBeEmpty();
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

test('workspace search returns member names without email role or internal ids', function () {
    $owner = createOutsider();
    $workspace = $owner->workspaceMemberships()->first()->workspace;
    $member = User::factory()->create([
        'name' => 'Priya Searchable',
        'email' => 'private-priya@example.test',
    ]);
    $workspace->members()->create([
        'user_id' => $member->id,
        'role' => WorkspaceMember::ROLE_MEMBER,
        'joined_at' => now(),
    ]);

    $response = $this->actingAs($owner)
        ->getJson(route('workspaces.search', ['workspace' => $workspace->public_id, 'q' => 'Priya']))
        ->assertOk();

    $response->assertJsonPath('members.0.id', $member->public_id)
        ->assertJsonPath('members.0.name', 'Priya Searchable')
        ->assertJsonMissing(['email' => 'private-priya@example.test'])
        ->assertJsonMissing(['role' => WorkspaceMember::ROLE_MEMBER]);

    expect($response->json('members.0'))->not->toHaveKeys(['email', 'role', 'user_id', 'workspace_id']);
});

test('workspace search finds canvas urls and treats wildcard characters literally', function () {
    $owner = createOutsider();
    $workspace = $owner->workspaceMemberships()->first()->workspace;
    $urlCanvas = Canvas::factory()->create([
        'workspace_id' => $workspace->id,
        'created_by_user_id' => $owner->id,
        'title' => 'Homepage',
        'normalized_url' => 'https://example.test/campaign-landing',
    ]);
    $literal = Project::factory()->create([
        'workspace_id' => $workspace->id,
        'created_by_user_id' => $owner->id,
        'name' => 'Release _x checklist',
    ]);
    Project::factory()->create([
        'workspace_id' => $workspace->id,
        'created_by_user_id' => $owner->id,
        'name' => 'Release ax checklist',
    ]);

    $urlResults = $this->actingAs($owner)
        ->getJson(route('workspaces.search', ['workspace' => $workspace->public_id, 'q' => 'campaign-landing']))
        ->assertOk()
        ->json();
    $literalResults = $this->actingAs($owner)
        ->getJson(route('workspaces.search', ['workspace' => $workspace->public_id, 'q' => '_x']))
        ->assertOk()
        ->json();

    expect($urlResults['canvases'])->toHaveCount(1)
        ->and($urlResults['canvases'][0]['id'])->toBe($urlCanvas->public_id)
        ->and($literalResults['projects'])->toHaveCount(1)
        ->and($literalResults['projects'][0]['id'])->toBe($literal->public_id);
});

test('workspace search hides restricted project content until current project access exists', function () {
    $viewer = createOutsider();
    $workspace = $viewer->workspaceMemberships()->first()->workspace;
    $project = Project::factory()->create([
        'workspace_id' => $workspace->id,
        'created_by_user_id' => $viewer->id,
        'name' => 'Secret Launch',
        'visibility' => Project::VISIBILITY_RESTRICTED,
    ]);
    $canvas = Canvas::factory()->create([
        'workspace_id' => $workspace->id,
        'project_id' => $project->id,
        'created_by_user_id' => $viewer->id,
        'title' => 'Secret Launch Canvas',
    ]);
    $thread = CommentThread::factory()->create([
        'workspace_id' => $workspace->id,
        'project_id' => $project->id,
        'canvas_id' => $canvas->id,
        'created_by_user_id' => $viewer->id,
    ]);
    Comment::factory()->create([
        'workspace_id' => $workspace->id,
        'comment_thread_id' => $thread->id,
        'author_user_id' => $viewer->id,
        'body' => 'Secret launch feedback',
    ]);

    $hidden = $this->actingAs($viewer)
        ->getJson(route('workspaces.search', ['workspace' => $workspace->public_id, 'q' => 'Secret']))
        ->assertOk()
        ->json();

    expect($hidden['projects'])->toBeEmpty()
        ->and($hidden['canvases'])->toBeEmpty()
        ->and($hidden['comment_threads'])->toBeEmpty();

    $project->members()->attach($viewer->id);
    $visible = $this->actingAs($viewer)
        ->getJson(route('workspaces.search', ['workspace' => $workspace->public_id, 'q' => 'Secret']))
        ->assertOk()
        ->json();

    expect($visible['projects'])->toHaveCount(1)
        ->and($visible['canvases'])->toHaveCount(1)
        ->and($visible['comment_threads'])->toHaveCount(1);
});

test('workspace search uses deterministic relevance and bounded pages', function () {
    $owner = createOutsider();
    $workspace = $owner->workspaceMemberships()->first()->workspace;

    foreach (['Zed Alpha', 'Alpha Beta', 'Alpha'] as $name) {
        Project::factory()->create([
            'workspace_id' => $workspace->id,
            'created_by_user_id' => $owner->id,
            'name' => $name,
        ]);
    }

    $first = $this->actingAs($owner)
        ->getJson(route('workspaces.search', [
            'workspace' => $workspace->public_id,
            'q' => 'alpha',
            'page' => 1,
            'per_page' => 2,
        ]))
        ->assertOk()
        ->json();
    $second = $this->actingAs($owner)
        ->getJson(route('workspaces.search', [
            'workspace' => $workspace->public_id,
            'q' => 'alpha',
            'page' => 2,
            'per_page' => 2,
        ]))
        ->assertOk()
        ->json();

    expect(array_column($first['projects'], 'name'))->toBe(['Alpha', 'Alpha Beta'])
        ->and($first['meta']['has_more']['projects'])->toBeTrue()
        ->and(array_column($second['projects'], 'name'))->toBe(['Zed Alpha'])
        ->and($second['meta'])->toMatchArray(['page' => 2, 'per_page' => 2]);
});

test('workspace search validates resource bounds', function () {
    $owner = createOutsider();
    $workspace = $owner->workspaceMemberships()->first()->workspace;

    $this->actingAs($owner)
        ->getJson(route('workspaces.search', [
            'workspace' => $workspace->public_id,
            'q' => str_repeat('a', 101),
            'per_page' => 21,
        ]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['q', 'per_page']);
});
