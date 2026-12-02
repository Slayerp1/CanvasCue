<?php

use App\Models\Canvas;
use App\Models\Project;
use App\Models\User;
use App\Models\WorkspaceMember;
use Inertia\Testing\AssertableInertia as Assert;

function privateSetup(): array
{
    [$workspace, $project, $canvas, $member, $owner] = createCommentableCanvas(WorkspaceMember::ROLE_MEMBER);
    // The canvas belongs to a teammate (not the workspace owner).
    $author = User::factory()->create();
    $workspace->members()->create(['user_id' => $author->id, 'role' => WorkspaceMember::ROLE_MEMBER, 'joined_at' => now()]);
    $canvas->forceFill(['created_by_user_id' => $author->id, 'title' => 'Secret pricing page'])->save();

    return [$workspace, $project, $canvas, $member, $owner, $author];
}

test('"Only me" makes a canvas private: guests off, owner and workspace admins only', function () {
    [, , $canvas, $member, $owner, $author] = privateSetup();
    $canvas->forceFill(['guest_access_mode' => Canvas::GUEST_ACCESS_LINK])->save();

    $this->actingAs($author)->post(route('canvases.settings.update', $canvas->public_id), [
        'guest_access_mode' => 'disabled',
        'guest_commenting_enabled' => true,
        'private' => true,
    ])->assertSessionHasNoErrors();

    $canvas->refresh();
    expect($canvas->is_private)->toBeTrue()->and($canvas->guest_access_mode)->toBe(Canvas::GUEST_ACCESS_DISABLED);

    $this->actingAs($author)->get(route('canvases.review', $canvas->public_id))->assertOk();
    $this->actingAs($owner)->get(route('canvases.review', $canvas->public_id))->assertOk(); // workspace owner
    $this->actingAs($member)->get(route('canvases.review', $canvas->public_id))->assertForbidden();
    $this->actingAs($member)->get(route('canvases.asset', $canvas->public_id))->assertForbidden();
});

test('private canvases are left out of other teammates\' dashboard, project page and search', function () {
    [$workspace, $project, $canvas, $member, , $author] = privateSetup();
    $canvas->forceFill(['is_private' => true])->save();

    $this->actingAs($member)->withSession(['active_workspace_id' => $workspace->id])->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('projects', fn ($projects) => collect($projects)->flatMap(fn ($p) => $p['canvases'])->where('id', $canvas->public_id)->isEmpty()));
    $this->actingAs($member)->get(route('projects.show', $project->public_id))
        ->assertInertia(fn (Assert $page) => $page->where('project.canvases', fn ($canvases) => collect($canvases)->where('id', $canvas->public_id)->isEmpty()));
    $this->actingAs($member)->withSession(['active_workspace_id' => $workspace->id])
        ->getJson(route('workspaces.search', ['workspace' => $workspace->public_id, 'q' => 'Secret']))->assertDontSee('Secret pricing page');

    $this->actingAs($author)->withSession(['active_workspace_id' => $workspace->id])->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('projects', fn ($projects) => collect($projects)->flatMap(fn ($p) => $p['canvases'])->where('id', $canvas->public_id)->isNotEmpty()));
});

test('a public project never exposes a private canvas to visitors', function () {
    [, $project, $canvas] = privateSetup();
    $project->forceFill(['visibility' => Project::VISIBILITY_PUBLIC])->save();
    $canvas->forceFill(['is_private' => true])->save();

    auth()->logout();
    $this->get(route('canvases.review', $canvas->public_id))->assertRedirect(route('login'));
});

test('switching back to "Only my team" makes the canvas visible to teammates again', function () {
    [, , $canvas, $member, , $author] = privateSetup();
    $canvas->forceFill(['is_private' => true])->save();

    $this->actingAs($author)->post(route('canvases.settings.update', $canvas->public_id), [
        'guest_access_mode' => 'invited',
        'guest_commenting_enabled' => true,
        'private' => false,
    ])->assertSessionHasNoErrors();

    $this->actingAs($member)->get(route('canvases.review', $canvas->public_id))->assertOk();
});
