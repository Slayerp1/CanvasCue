<?php

use App\Domain\Activity\Actions\RecordActivity;
use App\Models\Canvas;
use App\Models\CanvasShareLink;
use App\Models\Comment;
use App\Models\CommentThread;
use App\Models\Project;
use App\Models\User;
use App\Models\WorkspaceMember;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * A member who created a canvas, a thread and a comment, in a project then restricted without them.
 *
 * @return array{workspace: mixed, project: Project, canvas: Canvas, thread: CommentThread, comment: Comment, author: User, owner: User}
 */
function excludedAuthor(): array
{
    [$workspace, $project, $canvas, $author, $owner] = createCommentableCanvas(WorkspaceMember::ROLE_MEMBER);
    $canvas->forceFill(['created_by_user_id' => $author->id])->save();
    $thread = CommentThread::factory()->create(['workspace_id' => $workspace->id, 'project_id' => $project->id, 'canvas_id' => $canvas->id, 'created_by_user_id' => $author->id]);
    $comment = Comment::factory()->create(['workspace_id' => $workspace->id, 'comment_thread_id' => $thread->id, 'author_user_id' => $author->id, 'body' => 'Mine']);

    $project->forceFill(['visibility' => Project::VISIBILITY_RESTRICTED])->save();
    $project->members()->sync([$owner->id]);

    return ['workspace' => $workspace, 'project' => $project->fresh(), 'canvas' => $canvas->fresh(), 'thread' => $thread, 'comment' => $comment, 'author' => $author, 'owner' => $owner];
}

test('a canvas author loses control once a restricted project excludes them', function () {
    $s = excludedAuthor();

    expect(Gate::forUser($s['author'])->allows('view', $s['canvas']))->toBeFalse()
        ->and(Gate::forUser($s['author'])->allows('update', $s['canvas']))->toBeFalse();

    // Moving the canvas out of the project (which would expose it workspace-wide) is refused.
    $this->actingAs($s['author'])
        ->patchJson(route('canvases.move', $s['canvas']->public_id), ['project_id' => null])
        ->assertForbidden();
    expect($s['canvas']->fresh()->project_id)->toBe($s['project']->id);
});

test('authors cannot edit their comments or threads after losing access', function () {
    $s = excludedAuthor();

    expect(Gate::forUser($s['author'])->allows('update', $s['comment']))->toBeFalse()
        ->and(Gate::forUser($s['author'])->allows('delete', $s['comment']))->toBeFalse()
        ->and(Gate::forUser($s['author'])->allows('update', $s['thread']))->toBeFalse();

    // Still allowed while they can see the canvas.
    $s['project']->members()->attach($s['author']->id);
    expect(Gate::forUser($s['author'])->allows('update', $s['comment']->fresh()))->toBeTrue();
});

test('the activity feed hides restricted projects and other people\'s private canvases', function () {
    $s = excludedAuthor();
    app(RecordActivity::class)->handle($s['workspace']->id, $s['owner'], $s['canvas'], 'canvas.created', ['canvas_title' => 'Restricted launch']);
    $private = Canvas::factory()->create(['workspace_id' => $s['workspace']->id, 'project_id' => null, 'created_by_user_id' => $s['owner']->id, 'is_private' => true, 'title' => 'Owner only']);
    app(RecordActivity::class)->handle($s['workspace']->id, $s['owner'], $private, 'canvas.created', ['canvas_title' => 'Owner only']);
    app(RecordActivity::class)->handle($s['workspace']->id, $s['owner'], $s['project'], 'project.updated', ['project_name' => 'Restricted']);

    $this->actingAs($s['author'])->get(route('activity'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('activities', []))
        ->assertDontSee('Restricted launch')
        ->assertDontSee('Owner only');

    $this->actingAs($s['owner'])->get(route('activity'))
        ->assertInertia(fn (Assert $page) => $page->has('activities', 3));
});

test('a private canvas is never open to guests, even with a link left in place', function () {
    [, , $canvas, , $owner] = createCommentableCanvas();
    $canvas->forceFill(['guest_access_mode' => Canvas::GUEST_ACCESS_LINK, 'is_private' => true])->save();
    CanvasShareLink::query()->create(['canvas_id' => $canvas->id, 'token_hash' => hash('sha256', 'private-token'), 'created_by_user_id' => $owner->id]);

    $this->get('/guest/c/private-token')->assertNotFound();
});

test('a settings request that leaves out "private" cannot reopen a private canvas to guests', function () {
    [, , $canvas, , $owner] = createCommentableCanvas();
    $canvas->forceFill(['is_private' => true, 'guest_access_mode' => Canvas::GUEST_ACCESS_DISABLED])->save();

    $this->actingAs($owner)->post(route('canvases.settings.update', $canvas->public_id), [
        'guest_access_mode' => 'link',
        'guest_commenting_enabled' => true,
    ]);

    expect($canvas->fresh()->guest_access_mode)->toBe(Canvas::GUEST_ACCESS_DISABLED)
        ->and($canvas->fresh()->is_private)->toBeTrue();
});

test('test-fixture routes answer only on development hosts, whatever APP_ENV says', function () {
    $user = User::factory()->create();

    $this->post("http://app.example.com/_testing/login-user/{$user->public_id}")->assertNotFound();
    $this->assertGuest();

    $this->post("http://localhost/_testing/login-user/{$user->public_id}")->assertNoContent();
    $this->assertAuthenticatedAs($user);
});

test('project members can only be people in the workspace', function () {
    [$workspace, $project, , , $owner] = createCommentableCanvas();
    $outsider = createOutsider();

    $this->actingAs($owner)->patch(route('projects.update', $project->public_id), [
        'name' => $project->name,
        'visibility' => Project::VISIBILITY_RESTRICTED,
        'member_ids' => [$owner->public_id, $outsider->public_id],
    ])->assertSessionHasNoErrors();

    $members = $project->fresh()->members()->pluck('users.id')->all();
    expect($members)->toContain($owner->id)->not->toContain($outsider->id);
});
