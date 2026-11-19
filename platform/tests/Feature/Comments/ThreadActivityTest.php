<?php

use App\Models\CommentThread;
use App\Models\User;
use App\Models\WorkspaceMember;

test('a thread shows who created it, replied, and changed status, assignee and visibility, in order', function () {
    [$workspace, , $canvas, , $owner] = createCommentableCanvas();
    $designer = User::factory()->create(['name' => 'Dana Designer']);
    $workspace->members()->create(['user_id' => $designer->id, 'role' => WorkspaceMember::ROLE_MEMBER, 'joined_at' => now()]);

    $this->actingAs($owner)->post(route('canvases.review.comment-threads.store', $canvas->public_id), [
        'body' => 'Logo is blurry.',
        'anchor' => ['normalized' => ['x' => 0.5, 'y' => 0.5], 'viewport' => ['width' => 1200, 'height' => 800]],
    ]);
    $thread = CommentThread::query()->sole();
    $this->actingAs($owner)->post(route('review.comment-threads.comments.store', $thread->public_id), ['body' => 'Looking into it.']);
    $this->actingAs($owner)->post(route('review.comment-threads.status.update', $thread->public_id), ['status' => 'in_progress']);
    $this->actingAs($owner)->post(route('review.comment-threads.triage.update', $thread->public_id), ['assigned_to_user_id' => $designer->public_id, 'priority' => 'normal']);
    $this->actingAs($owner)->postJson(route('canvases.review.comment-threads.bulk', $canvas->public_id), ['thread_ids' => [$thread->public_id], 'action' => 'visibility', 'visibility' => 'team']);

    $activity = $this->actingAs($owner)->getJson(route('review.comment-threads.activity', $thread->public_id))->assertOk()->json('activity');

    expect(array_column($activity, 'text'))->toBe([
        'created this comment',
        'replied',
        'moved this from Active to In Progress',
        'assigned this to Dana Designer',
        'made this team-only',
    ])->and($activity[0]['isYou'])->toBeTrue()
        ->and($activity[0]['id'])->toMatch('/^[0-9A-Z]{26}$/');
});

test('activity is members only and never crosses workspaces', function () {
    [, , $canvas, , $owner] = createCommentableCanvas();
    $this->actingAs($owner)->post(route('canvases.review.comment-threads.store', $canvas->public_id), [
        'body' => 'Spacing.',
        'anchor' => ['normalized' => ['x' => 0.5, 'y' => 0.5], 'viewport' => ['width' => 1200, 'height' => 800]],
    ]);
    $thread = CommentThread::query()->sole();

    $this->actingAs(createOutsider())->getJson(route('review.comment-threads.activity', $thread->public_id))->assertForbidden();
    auth()->logout();
    $this->getJson(route('review.comment-threads.activity', $thread->public_id))->assertUnauthorized();
});
