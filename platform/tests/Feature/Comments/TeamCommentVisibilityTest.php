<?php

use App\Models\Canvas;
use App\Models\CanvasShareLink;
use App\Models\Comment;
use App\Models\CommentThread;
use Illuminate\Support\Facades\Cookie;
use Inertia\Testing\AssertableInertia as Assert;

function teamVisibilityAnchor(): array
{
    return [
        'normalized' => ['x' => 0.25, 'y' => 0.5],
        'viewport' => ['width' => 1440, 'height' => 900],
        'route' => ['path' => '/', 'title' => 'Home'],
        'scroll' => ['x' => 0, 'y' => 0],
    ];
}

function createTeamVisibilityCanvas(string $token): array
{
    [, , $canvas, $member, $owner] = createCommentableCanvas();
    $canvas->forceFill([
        'guest_access_mode' => Canvas::GUEST_ACCESS_LINK,
        'guest_commenting_enabled' => true,
    ])->save();

    CanvasShareLink::query()->create([
        'canvas_id' => $canvas->id,
        'token_hash' => hash('sha256', $token),
        'created_by_user_id' => $owner->id,
    ]);

    return [$canvas, $member];
}

test('members can create a team-only thread that guests never receive', function () {
    [$canvas, $member] = createTeamVisibilityCanvas('team-thread-token');

    $this->actingAs($member)
        ->post(route('canvases.review.comment-threads.store', $canvas->public_id), [
            'body' => 'Internal-only pricing concern.',
            'visibility' => CommentThread::VISIBILITY_TEAM,
            'anchor' => teamVisibilityAnchor(),
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $thread = CommentThread::query()->with('comments')->sole();
    expect($thread->visibility)->toBe(CommentThread::VISIBILITY_TEAM)
        ->and($thread->comments->sole()->visibility)->toBe(Comment::VISIBILITY_TEAM);

    $this->actingAs($member)
        ->get(route('canvases.review', $canvas->public_id))
        ->assertInertia(fn (Assert $page) => $page
            ->where('canvas.review.threads.0.visibility', CommentThread::VISIBILITY_TEAM)
            ->where('canvas.review.threads.0.comments.0.visibility', Comment::VISIBILITY_TEAM));

    auth()->logout();

    $this->get(route('guest.canvases.show', 'team-thread-token'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('canvas.review.threads', 0))
        ->assertDontSee('Internal-only pricing concern.');
});

test('members can add a team-only reply to a public thread without exposing it to guests', function () {
    [$canvas, $member] = createTeamVisibilityCanvas('team-reply-token');

    $this->actingAs($member)
        ->post(route('canvases.review.comment-threads.store', $canvas->public_id), [
            'body' => 'Client-visible feedback.',
            'anchor' => teamVisibilityAnchor(),
        ])
        ->assertRedirect();
    $thread = CommentThread::query()->sole();
    expect($thread->visibility)->toBe(CommentThread::VISIBILITY_PUBLIC);

    $this->actingAs($member)
        ->post(route('review.comment-threads.comments.store', $thread->public_id), [
            'body' => 'Internal note about effort.',
            'visibility' => Comment::VISIBILITY_TEAM,
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    expect($thread->comments()->latest('id')->firstOrFail()->visibility)->toBe(Comment::VISIBILITY_TEAM);

    auth()->logout();

    $this->get(route('guest.canvases.show', 'team-reply-token'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('canvas.review.threads', 1)
            ->has('canvas.review.threads.0.comments', 1))
        ->assertSee('Client-visible feedback.')
        ->assertDontSee('Internal note about effort.');
});

test('replies on a team-only thread stay team-only even when public is requested', function () {
    [$canvas, $member] = createTeamVisibilityCanvas('team-forced-token');

    $this->actingAs($member)->post(route('canvases.review.comment-threads.store', $canvas->public_id), [
        'body' => 'Internal thread.',
        'visibility' => CommentThread::VISIBILITY_TEAM,
        'anchor' => teamVisibilityAnchor(),
    ]);
    $thread = CommentThread::query()->sole();

    $this->actingAs($member)
        ->post(route('review.comment-threads.comments.store', $thread->public_id), [
            'body' => 'Attempted public reply.',
            'visibility' => Comment::VISIBILITY_PUBLIC,
        ])
        ->assertRedirect();

    expect($thread->comments()->latest('id')->firstOrFail()->visibility)->toBe(Comment::VISIBILITY_TEAM);
});

test('guests cannot create team-only threads', function () {
    [$canvas] = createTeamVisibilityCanvas('guest-team-token');

    $this->post('/guest/c/guest-team-token/identify', ['name' => 'Client Reviewer'])->assertRedirect();
    $cookieName = 'canvascue_guest_'.$canvas->public_id;
    $this->withCookie($cookieName, Cookie::queued($cookieName)->getValue());

    $this->post('/guest/c/guest-team-token/threads', [
        'body' => 'Guest feedback.',
        'visibility' => CommentThread::VISIBILITY_TEAM,
        'canvas_version_id' => $canvas->versions()->firstOrFail()->public_id,
        'anchor' => teamVisibilityAnchor(),
    ])->assertRedirect();

    $thread = CommentThread::query()->with('comments')->sole();
    expect($thread->visibility)->toBe(CommentThread::VISIBILITY_PUBLIC)
        ->and($thread->comments->sole()->visibility)->toBe(Comment::VISIBILITY_PUBLIC);
});

test('unknown visibility values are rejected', function () {
    [$canvas, $member] = createTeamVisibilityCanvas('invalid-visibility-token');

    $this->actingAs($member)
        ->post(route('canvases.review.comment-threads.store', $canvas->public_id), [
            'body' => 'Feedback.',
            'visibility' => 'everyone',
            'anchor' => teamVisibilityAnchor(),
        ])
        ->assertSessionHasErrors('visibility');

    expect(CommentThread::query()->count())->toBe(0);
});

test('another workspace cannot create team-only threads on this canvas', function () {
    [$canvas] = createTeamVisibilityCanvas('cross-tenant-token');

    $this->actingAs(createOutsider())
        ->post(route('canvases.review.comment-threads.store', $canvas->public_id), [
            'body' => 'Cross-tenant attempt.',
            'visibility' => CommentThread::VISIBILITY_TEAM,
            'anchor' => teamVisibilityAnchor(),
        ])
        ->assertForbidden();

    expect(CommentThread::query()->count())->toBe(0);
});
