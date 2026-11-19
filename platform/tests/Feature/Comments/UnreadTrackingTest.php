<?php

use App\Models\Canvas;
use App\Models\CanvasShareLink;
use App\Models\Comment;
use App\Models\CommentThread;
use App\Models\CommentThreadRead;
use App\Models\User;
use App\Models\WorkspaceMember;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

function unreadSetup(): array
{
    [$workspace, $project, $canvas, $member, $owner] = createCommentableCanvas(WorkspaceMember::ROLE_MEMBER);
    $thread = CommentThread::factory()->create([
        'workspace_id' => $workspace->id,
        'project_id' => $project->id,
        'canvas_id' => $canvas->id,
        'created_by_user_id' => $owner->id,
    ]);
    Comment::factory()->create([
        'workspace_id' => $workspace->id,
        'comment_thread_id' => $thread->id,
        'author_user_id' => $owner->id,
        'body' => 'Owner feedback.',
        'created_at' => now()->subMinutes(10),
    ]);

    return [$canvas, $thread, $member, $owner];
}

function reviewThreadUnread($test, User $user, Canvas $canvas): bool
{
    $unread = null;
    $test->actingAs($user)
        ->get(route('canvases.review', $canvas->public_id))
        ->assertInertia(function (Assert $page) use (&$unread) {
            $unread = $page->toArray()['props']['canvas']['review']['threads'][0]['unread'];
        });

    return $unread;
}

test('a comment from someone else is unread until the member opens the thread', function () {
    [$canvas, $thread, $member, $owner] = unreadSetup();

    expect(reviewThreadUnread($this, $member, $canvas))->toBeTrue()
        // The author's own comment is never unread for the author.
        ->and(reviewThreadUnread($this, $owner, $canvas))->toBeFalse();

    $this->actingAs($member)->postJson(route('review.comment-threads.read', $thread->public_id))->assertOk();

    expect(reviewThreadUnread($this, $member, $canvas))->toBeFalse();
});

test('a newer reply from someone else makes the thread unread again', function () {
    [$canvas, $thread, $member, $owner] = unreadSetup();
    $this->actingAs($member)->postJson(route('review.comment-threads.read', $thread->public_id))->assertOk();

    Carbon::setTestNow(now()->addMinute());
    Comment::factory()->create([
        'workspace_id' => $thread->workspace_id,
        'comment_thread_id' => $thread->id,
        'author_user_id' => $owner->id,
        'body' => 'Follow-up.',
    ]);

    expect(reviewThreadUnread($this, $member, $canvas))->toBeTrue();
    Carbon::setTestNow();
});

test('the single-thread endpoint reports unread state for realtime refreshes', function () {
    [, $thread, $member] = unreadSetup();

    $this->actingAs($member)
        ->getJson(route('review.comment-threads.show', $thread->public_id))
        ->assertJsonPath('thread.unread', true);
});

test('mark all as read covers every thread on the canvas', function () {
    [$canvas, , $member] = unreadSetup();

    $this->actingAs($member)->postJson(route('canvases.review.read-all', $canvas->public_id))->assertOk();

    expect(reviewThreadUnread($this, $member, $canvas))->toBeFalse()
        ->and(CommentThreadRead::query()->where('user_id', $member->id)->count())->toBe(1);
});

test('another workspace cannot mark threads read or probe them', function () {
    [$canvas, $thread] = unreadSetup();
    $outsider = createOutsider();

    $this->actingAs($outsider)->postJson(route('review.comment-threads.read', $thread->public_id))->assertForbidden();
    $this->actingAs($outsider)->postJson(route('canvases.review.read-all', $canvas->public_id))->assertForbidden();

    expect(CommentThreadRead::query()->count())->toBe(0);
});

test('guests have no read state and cannot call the read endpoints', function () {
    [$canvas, $thread, , $owner] = unreadSetup();
    $canvas->forceFill(['guest_access_mode' => Canvas::GUEST_ACCESS_LINK])->save();
    CanvasShareLink::query()->create(['canvas_id' => $canvas->id, 'token_hash' => hash('sha256', 'unread-guest'), 'created_by_user_id' => $owner->id]);

    $this->get('/guest/c/unread-guest')
        ->assertInertia(fn (Assert $page) => $page->where('canvas.review.threads.0.unread', false));

    $this->postJson(route('review.comment-threads.read', $thread->public_id))->assertUnauthorized();
});
