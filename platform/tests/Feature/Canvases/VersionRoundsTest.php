<?php

use App\Domain\Canvases\Actions\CreateCanvasVersion;
use App\Models\Canvas;
use App\Models\CanvasReviewDecision;
use App\Models\Comment;
use App\Models\CommentThread;

/** Batch B: older versions are replies-only, versions can be renamed or deleted, approvals are per round. */
function anchorPayload(): array
{
    return ['normalized' => ['x' => 0.5, 'y' => 0.5], 'viewport' => ['width' => 1280, 'height' => 800], 'route' => ['path' => '/']];
}

function threadOn($canvas, $version, $author): CommentThread
{
    $thread = CommentThread::factory()->create([
        'workspace_id' => $canvas->workspace_id,
        'project_id' => $canvas->project_id,
        'canvas_id' => $canvas->id,
        'canvas_version_id' => $version->id,
        'created_by_user_id' => $author->id,
    ]);
    Comment::factory()->create(['workspace_id' => $canvas->workspace_id, 'comment_thread_id' => $thread->id, 'author_user_id' => $author->id]);

    return $thread;
}

test('older versions take replies but no new threads; the latest takes both', function () {
    [, , $canvas, , $owner] = createCommentableCanvas();
    $v1 = $canvas->versions()->sole();
    $oldThread = threadOn($canvas, $v1, $owner);
    $v2 = app(CreateCanvasVersion::class)->execute($canvas, $owner);

    $this->actingAs($owner)->post(route('canvases.review.comment-threads.store', $canvas->public_id), [
        'body' => 'On the old round', 'anchor' => anchorPayload(), 'canvas_version_id' => $v1->public_id,
    ])->assertSessionHasErrors('canvas_version_id');
    expect(CommentThread::query()->where('canvas_version_id', $v1->id)->count())->toBe(1);

    $this->actingAs($owner)->post(route('review.comment-threads.comments.store', $oldThread->public_id), ['body' => 'Reply still works'])
        ->assertSessionHasNoErrors();
    expect($oldThread->comments()->count())->toBe(2);

    $this->actingAs($owner)->post(route('canvases.review.comment-threads.store', $canvas->public_id), [
        'body' => 'On the new round', 'anchor' => anchorPayload(), 'canvas_version_id' => $v2->public_id,
    ])->assertSessionHasNoErrors();
    expect(CommentThread::query()->where('canvas_version_id', $v2->id)->count())->toBe(1);
});

test('the review page tells the client whether the viewed version is the latest, with per-version counts', function () {
    [, , $canvas, , $owner] = createCommentableCanvas();
    threadOn($canvas, $canvas->versions()->sole(), $owner);
    app(CreateCanvasVersion::class)->execute($canvas, $owner);

    $this->actingAs($owner)->get(route('canvases.review', ['canvas' => $canvas->public_id, 'version' => 1]))
        ->assertInertia(fn ($page) => $page->where('canvas.currentVersion.isLatest', false)
            ->where('canvas.versions.1.threadCount', 1)
            ->where('canvas.versions.0.threadCount', 0));
    $this->actingAs($owner)->get(route('canvases.review', $canvas->public_id))
        ->assertInertia(fn ($page) => $page->where('canvas.currentVersion.isLatest', true));
});

test('members rename versions; outsiders and versions of other canvases are refused', function () {
    [, , $canvas, , $owner] = createCommentableCanvas();
    $version = $canvas->versions()->sole();
    [, , $otherCanvas, , $otherOwner] = createCommentableCanvas();

    $this->actingAs($owner)->patch(route('canvases.versions.update', [$canvas->public_id, $version->public_id]), ['name' => '  After client call  '])
        ->assertRedirect();
    expect($version->fresh()->name)->toBe('After client call');

    $this->actingAs($owner)->patch(route('canvases.versions.update', [$canvas->public_id, $version->public_id]), ['name' => ''])->assertRedirect();
    expect($version->fresh()->name)->toBeNull();

    $this->actingAs(createOutsider())->patch(route('canvases.versions.update', [$canvas->public_id, $version->public_id]), ['name' => 'x'])->assertForbidden();
    $this->actingAs($otherOwner)->patch(route('canvases.versions.update', [$otherCanvas->public_id, $version->public_id]), ['name' => 'x'])->assertNotFound();
});

test('older versions can be deleted with their comments; the latest version never', function () {
    [, , $canvas, , $owner] = createCommentableCanvas();
    $v1 = $canvas->versions()->sole();
    $doomed = threadOn($canvas, $v1, $owner);
    $v2 = app(CreateCanvasVersion::class)->execute($canvas, $owner);
    $kept = threadOn($canvas, $v2, $owner);

    $this->actingAs($owner)->delete(route('canvases.versions.destroy', [$canvas->public_id, $v2->public_id]))
        ->assertSessionHasErrors('version');
    $this->actingAs(createOutsider())->delete(route('canvases.versions.destroy', [$canvas->public_id, $v1->public_id]))->assertForbidden();

    $this->actingAs($owner)->delete(route('canvases.versions.destroy', [$canvas->public_id, $v1->public_id]))
        ->assertRedirect(route('canvases.review', $canvas->public_id));

    expect($canvas->versions()->count())->toBe(1)
        ->and(CommentThread::query()->withoutGlobalScopes()->find($doomed->id))->toBeNull()
        ->and(CommentThread::query()->find($kept->id))->not->toBeNull();
    $this->actingAs($owner)->get(route('canvases.review', $canvas->public_id))->assertOk();
});

test('a new version reopens a finished review, and Next steps only counts this round', function () {
    [, , $canvas, , $owner] = createCommentableCanvas();
    $this->actingAs($owner)->post(route('canvases.review.finish', $canvas->public_id))->assertRedirect();
    expect($canvas->fresh()->status)->toBe(Canvas::STATUS_REVIEW_FINISHED);

    $v2 = app(CreateCanvasVersion::class)->execute($canvas->fresh(), $owner);
    $canvas->refresh();
    expect($canvas->status)->toBe(Canvas::STATUS_ACTIVE)
        ->and($canvas->review_finished_at)->toBeNull()
        ->and(CanvasReviewDecision::query()->count())->toBe(1);

    $summary = $this->actingAs($owner)->getJson(route('canvases.review.next-steps', $canvas->public_id))->assertOk()->json();
    expect(json_encode($summary))->not->toContain('Approved by');

    // The new round can be decided again.
    $this->actingAs($owner)->post(route('canvases.review.finish', $canvas->public_id))->assertRedirect();
    expect(CanvasReviewDecision::query()->where('canvas_version_id', $v2->id)->count())->toBe(1);
});
