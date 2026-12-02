<?php

use App\Models\Canvas;
use App\Models\CanvasShareLink;
use App\Models\Comment;
use App\Models\CommentThread;
use App\Models\User;
use App\Models\WorkspaceMember;
use Inertia\Testing\AssertableInertia as Assert;

function bulkThreads(Canvas $canvas, User $author, int $count, array $attributes = []): array
{
    return collect(range(1, $count))->map(function () use ($canvas, $author, $attributes) {
        $thread = CommentThread::factory()->create([
            'workspace_id' => $canvas->workspace_id,
            'project_id' => $canvas->project_id,
            'canvas_id' => $canvas->id,
            'created_by_user_id' => $author->id,
            ...$attributes,
        ]);
        Comment::factory()->create([
            'workspace_id' => $canvas->workspace_id,
            'comment_thread_id' => $thread->id,
            'author_user_id' => $author->id,
            'visibility' => $thread->visibility,
        ]);

        return $thread;
    })->all();
}

function bulk($test, User $user, Canvas $canvas, array $threads, string $action, array $extra = [])
{
    return $test->actingAs($user)->postJson(route('canvases.review.comment-threads.bulk', $canvas->public_id), [
        'thread_ids' => array_map(fn ($thread) => is_string($thread) ? $thread : $thread->public_id, $threads),
        'action' => $action,
        ...$extra,
    ]);
}

test('managers resolve, assign and change visibility of many threads at once', function () {
    [$workspace, , $canvas, , $owner] = createCommentableCanvas();
    $assignee = User::factory()->create();
    $workspace->members()->create(['user_id' => $assignee->id, 'role' => WorkspaceMember::ROLE_MEMBER, 'joined_at' => now()]);
    $threads = bulkThreads($canvas, $owner, 3);

    bulk($this, $owner, $canvas, $threads, 'status', ['status' => 'resolved'])->assertOk()->assertJson(['updated' => 3, 'skipped' => 0]);
    bulk($this, $owner, $canvas, $threads, 'assign', ['assignee_id' => $assignee->public_id])->assertOk()->assertJson(['updated' => 3]);
    bulk($this, $owner, $canvas, $threads, 'visibility', ['visibility' => 'team'])->assertOk()->assertJson(['updated' => 3]);

    foreach ($threads as $thread) {
        $thread->refresh();
        expect($thread->status)->toBe('resolved')
            ->and($thread->assigned_to_user_id)->toBe($assignee->id)
            ->and($thread->visibility)->toBe('team')
            ->and($thread->comments()->oldest('id')->first()->visibility)->toBe('team');
    }
});

test('status moves that are not allowed directly are skipped and reported', function () {
    [, , $canvas, , $owner] = createCommentableCanvas();
    [$open] = bulkThreads($canvas, $owner, 1);
    [$inProgress] = bulkThreads($canvas, $owner, 1, ['status' => 'in_progress']);

    // open -> in_review is not a direct move; in_progress -> in_review is.
    bulk($this, $owner, $canvas, [$open, $inProgress], 'status', ['status' => 'in_review'])
        ->assertOk()->assertJson(['updated' => 1, 'skipped' => 1, 'invalidTransition' => 1]);
    expect($open->fresh()->status)->toBe('open')->and($inProgress->fresh()->status)->toBe('in_review');
});

test('members only change threads they may edit; the rest are skipped', function () {
    [, , $canvas, $member, $owner] = createCommentableCanvas(WorkspaceMember::ROLE_MEMBER);
    [$own] = bulkThreads($canvas, $member, 1);
    [$someoneElses] = bulkThreads($canvas, $owner, 1);

    bulk($this, $member, $canvas, [$own, $someoneElses], 'status', ['status' => 'resolved'])
        ->assertOk()->assertJson(['updated' => 1, 'skipped' => 1, 'notAllowed' => 1]);
    expect($own->fresh()->status)->toBe('resolved')->and($someoneElses->fresh()->status)->toBe('open');
});

test('another workspace cannot act on threads, and foreign thread ids are ignored', function () {
    [, , $canvas, , $owner] = createCommentableCanvas();
    [, , $otherCanvas, , $otherOwner] = createCommentableCanvas();
    $threads = bulkThreads($canvas, $owner, 2);
    [$foreign] = bulkThreads($otherCanvas, $otherOwner, 1);

    bulk($this, createOutsider(), $canvas, $threads, 'delete')->assertForbidden();
    // A thread from another canvas sent to this canvas's endpoint is not touched.
    bulk($this, $owner, $canvas, [$threads[0], $foreign], 'delete')->assertOk()->assertJson(['updated' => 1, 'skipped' => 1]);
    expect(CommentThread::query()->whereKey($foreign->id)->exists())->toBeTrue();
});

test('delete archives threads: they vanish everywhere, keep their numbers, and stay in the database', function () {
    [, , $canvas, , $owner] = createCommentableCanvas();
    [$first, $second, $third] = bulkThreads($canvas, $owner, 3);

    bulk($this, $owner, $canvas, [$second], 'delete')->assertOk()->assertJson(['updated' => 1]);

    expect(CommentThread::query()->where('canvas_id', $canvas->id)->count())->toBe(2)
        ->and(CommentThread::withoutGlobalScope(CommentThread::SCOPE_ACTIVE)->whereKey($second->id)->value('archived_at'))->not->toBeNull();

    $this->actingAs($owner)->getJson(route('review.comment-threads.show', $second->public_id))->assertNotFound();
    $this->actingAs($owner)->get(route('canvases.review', $canvas->public_id))
        ->assertInertia(fn (Assert $page) => $page
            ->where('canvas.review.threads', fn ($threads) => collect($threads)->pluck('id')->sort()->values()->all() === collect([$first->public_id, $third->public_id])->sort()->values()->all())
            ->where('canvas.review.threads', fn ($threads) => collect($threads)->firstWhere('id', $third->public_id)['number'] === 3));
});

test('making threads team-only hides them from guests', function () {
    [, , $canvas, , $owner] = createCommentableCanvas();
    $canvas->forceFill(['guest_access_mode' => Canvas::GUEST_ACCESS_LINK])->save();
    CanvasShareLink::query()->create(['canvas_id' => $canvas->id, 'token_hash' => hash('sha256', 'bulk-guest'), 'created_by_user_id' => $owner->id]);
    [$thread] = bulkThreads($canvas, $owner, 1);

    bulk($this, $owner, $canvas, [$thread], 'visibility', ['visibility' => 'team'])->assertOk();
    auth()->logout();

    $this->get('/guest/c/bulk-guest')->assertInertia(fn (Assert $page) => $page->where('canvas.review.threads', []));
});

test('input is validated', function () {
    [, , $canvas, , $owner] = createCommentableCanvas();
    $threads = bulkThreads($canvas, $owner, 1);

    bulk($this, $owner, $canvas, $threads, 'explode')->assertUnprocessable()->assertJsonValidationErrors('action');
    bulk($this, $owner, $canvas, $threads, 'status', ['status' => 'done'])->assertUnprocessable()->assertJsonValidationErrors('status');
    bulk($this, $owner, $canvas, [], 'delete')->assertUnprocessable()->assertJsonValidationErrors('thread_ids');
    bulk($this, $owner, $canvas, $threads, 'assign', ['assignee_id' => createOutsider()->public_id])->assertUnprocessable()->assertJsonValidationErrors('assignee_id');
});
