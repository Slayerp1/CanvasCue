<?php

use App\Models\Comment;
use App\Models\CommentThread;

/** Review parity batch A: single-thread visibility and the preview mode recorded with new comments. */
function visibilityThread($canvas, $author, string $visibility = 'public'): CommentThread
{
    $thread = CommentThread::factory()->create([
        'workspace_id' => $canvas->workspace_id,
        'project_id' => $canvas->project_id,
        'canvas_id' => $canvas->id,
        'created_by_user_id' => $author->id,
        'visibility' => $visibility,
    ]);
    Comment::factory()->create([
        'workspace_id' => $canvas->workspace_id,
        'comment_thread_id' => $thread->id,
        'author_user_id' => $author->id,
        'visibility' => $visibility,
    ]);

    return $thread;
}

test('members switch one thread between team-only and everyone; the first comment follows', function () {
    [, , $canvas, , $owner] = createCommentableCanvas();
    $thread = visibilityThread($canvas, $owner);

    $this->actingAs($owner)->post(route('review.comment-threads.visibility.update', $thread->public_id), ['visibility' => 'team'])
        ->assertRedirect()->assertSessionHasNoErrors();
    expect($thread->fresh()->visibility)->toBe('team')
        ->and($thread->comments()->oldest('id')->first()->visibility)->toBe(Comment::VISIBILITY_TEAM);

    $this->actingAs($owner)->post(route('review.comment-threads.visibility.update', $thread->public_id), ['visibility' => 'public'])->assertRedirect();
    expect($thread->fresh()->visibility)->toBe('public');
});

test('visibility changes are validated, and outsiders and signed-out visitors are refused', function () {
    [, , $canvas, , $owner] = createCommentableCanvas();
    $thread = visibilityThread($canvas, $owner);

    $this->actingAs($owner)->post(route('review.comment-threads.visibility.update', $thread->public_id), ['visibility' => 'secret'])
        ->assertSessionHasErrors('visibility');
    $this->actingAs(createOutsider())->post(route('review.comment-threads.visibility.update', $thread->public_id), ['visibility' => 'team'])
        ->assertForbidden();
    $this->app['auth']->forgetGuards();
    $this->post(route('review.comment-threads.visibility.update', $thread->public_id), ['visibility' => 'team'])->assertRedirect(route('login'));

    expect($thread->fresh()->visibility)->toBe('public');
});

test('new comments record the preview mode they were left in; unknown modes are dropped', function () {
    [, , $canvas, , $owner] = createCommentableCanvas();
    $anchor = fn (?string $mode) => [
        'normalized' => ['x' => 0.5, 'y' => 0.5],
        'viewport' => array_filter(['width' => 375, 'height' => 812, 'mode' => $mode]),
        'route' => ['path' => '/'],
    ];

    $this->actingAs($owner)->post(route('canvases.review.comment-threads.store', $canvas->public_id), ['body' => 'Phone', 'anchor' => $anchor('mobile')])
        ->assertSessionHasNoErrors();
    // toEqual, not toBe: MySQL's JSON column reorders object keys.
    expect(CommentThread::query()->latest('id')->first()->anchor['viewport'])->toEqual(['width' => 375, 'height' => 812, 'mode' => 'mobile']);

    $this->actingAs($owner)->post(route('canvases.review.comment-threads.store', $canvas->public_id), ['body' => 'Bad', 'anchor' => $anchor('watch')])
        ->assertSessionHasErrors('anchor.viewport.mode');

    $this->actingAs($owner)->post(route('canvases.review.comment-threads.store', $canvas->public_id), ['body' => 'Old client', 'anchor' => $anchor(null)])
        ->assertSessionHasNoErrors();
    expect(CommentThread::query()->latest('id')->first()->anchor['viewport'])->toEqual(['width' => 375, 'height' => 812]);
});
