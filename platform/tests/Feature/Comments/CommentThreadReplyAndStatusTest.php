<?php

use App\Models\Canvas;
use App\Models\Comment;
use App\Models\CommentThread;
use App\Models\User;
use App\Models\WorkspaceMember;

test('authorized workspace user can reply to a comment thread', function () {
    [, , $canvas, $reviewer, $owner] = createCommentableCanvas(WorkspaceMember::ROLE_REVIEWER);
    $thread = CommentThread::factory()->create([
        'workspace_id' => $canvas->workspace_id,
        'project_id' => $canvas->project_id,
        'canvas_id' => $canvas->id,
        'created_by_user_id' => $owner->id,
    ]);

    $this
        ->actingAs($reviewer)
        ->post(route('review.comment-threads.comments.store', $thread->public_id), [
            'body' => 'I can confirm this needs to move.',
        ])
        ->assertRedirect()
        ->assertSessionHas('status', 'comment-reply-created');

    $this->assertDatabaseHas('comments', [
        'workspace_id' => $canvas->workspace_id,
        'comment_thread_id' => $thread->id,
        'author_user_id' => $reviewer->id,
        'body' => 'I can confirm this needs to move.',
    ]);
});

test('review page lists thread replies in chronological order', function () {
    [, , $canvas, $owner] = createCommentableCanvas();
    $thread = CommentThread::factory()->create([
        'workspace_id' => $canvas->workspace_id,
        'project_id' => $canvas->project_id,
        'canvas_id' => $canvas->id,
        'created_by_user_id' => $owner->id,
    ]);
    Comment::factory()->create([
        'workspace_id' => $canvas->workspace_id,
        'comment_thread_id' => $thread->id,
        'author_user_id' => $owner->id,
        'body' => 'Initial point.',
        'metadata' => ['kind' => 'thread_initial_comment'],
        'created_at' => now()->subMinute(),
    ]);
    Comment::factory()->create([
        'workspace_id' => $canvas->workspace_id,
        'comment_thread_id' => $thread->id,
        'author_user_id' => $owner->id,
        'body' => 'Follow-up reply.',
        'metadata' => ['kind' => 'thread_reply'],
        'created_at' => now(),
    ]);

    $this
        ->actingAs($owner)
        ->get(route('canvases.review', $canvas->public_id))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('canvas.review.threads.0.comments.0.body', 'Initial point.')
            ->where('canvas.review.threads.0.comments.0.kind', 'thread_initial_comment')
            ->where('canvas.review.threads.0.comments.1.body', 'Follow-up reply.')
            ->where('canvas.review.threads.0.comments.1.kind', 'thread_reply')
        );
});

test('thread creator can move thread through supported statuses', function () {
    [, , $canvas, $owner] = createCommentableCanvas();
    $thread = CommentThread::factory()->create([
        'workspace_id' => $canvas->workspace_id,
        'project_id' => $canvas->project_id,
        'canvas_id' => $canvas->id,
        'created_by_user_id' => $owner->id,
        'status' => CommentThread::STATUS_OPEN,
    ]);

    $this
        ->actingAs($owner)
        ->post(route('review.comment-threads.status.update', $thread->public_id), [
            'status' => CommentThread::STATUS_IN_PROGRESS,
        ])
        ->assertRedirect()
        ->assertSessionHas('status', 'comment-thread-status-updated');

    expect($thread->refresh()->status)->toBe(CommentThread::STATUS_IN_PROGRESS)
        ->and($thread->resolved_at)->toBeNull();

    $this
        ->actingAs($owner)
        ->post(route('review.comment-threads.status.update', $thread->public_id), [
            'status' => CommentThread::STATUS_RESOLVED,
        ])
        ->assertRedirect();

    expect($thread->refresh()->status)->toBe(CommentThread::STATUS_RESOLVED)
        ->and($thread->resolved_at)->not->toBeNull();
});

test('unsupported status transitions are rejected', function () {
    [, , $canvas, $owner] = createCommentableCanvas();
    $thread = CommentThread::factory()->create([
        'workspace_id' => $canvas->workspace_id,
        'project_id' => $canvas->project_id,
        'canvas_id' => $canvas->id,
        'created_by_user_id' => $owner->id,
        'status' => CommentThread::STATUS_OPEN,
    ]);

    $this
        ->actingAs($owner)
        ->from(route('canvases.review', $canvas->public_id))
        ->post(route('review.comment-threads.status.update', $thread->public_id), [
            'status' => CommentThread::STATUS_IN_REVIEW,
        ])
        ->assertRedirect(route('canvases.review', $canvas->public_id))
        ->assertSessionHasErrors('status');

    expect($thread->refresh()->status)->toBe(CommentThread::STATUS_OPEN);
});

test('authorized thread manager can assign and prioritize a thread', function () {
    [, , $canvas, $owner] = createCommentableCanvas();
    $assignee = User::factory()->create(['name' => 'Assigned Reviewer']);
    WorkspaceMember::query()->create([
        'workspace_id' => $canvas->workspace_id,
        'user_id' => $assignee->id,
        'role' => WorkspaceMember::ROLE_REVIEWER,
        'joined_at' => now(),
    ]);
    $thread = CommentThread::factory()->create([
        'workspace_id' => $canvas->workspace_id,
        'project_id' => $canvas->project_id,
        'canvas_id' => $canvas->id,
        'created_by_user_id' => $owner->id,
        'priority' => 'normal',
    ]);

    $this
        ->actingAs($owner)
        ->post(route('review.comment-threads.triage.update', $thread->public_id), [
            'assigned_to_user_id' => $assignee->public_id,
            'priority' => 'urgent',
        ])
        ->assertRedirect()
        ->assertSessionHas('status', 'comment-thread-triage-updated');

    expect($thread->refresh()->assigned_to_user_id)->toBe($assignee->id)
        ->and($thread->priority)->toBe('urgent');

    $this
        ->actingAs($owner)
        ->get(route('canvases.review', $canvas->public_id))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('canvas.review.threads.0.assignee.name', 'Assigned Reviewer')
            ->where('canvas.review.threads.0.priority', 'urgent')
        );
});

test('triage rejects assignees outside the workspace and unsupported priorities', function () {
    [, , $canvas, $owner] = createCommentableCanvas();
    $outsider = User::factory()->create();
    $thread = CommentThread::factory()->create([
        'workspace_id' => $canvas->workspace_id,
        'project_id' => $canvas->project_id,
        'canvas_id' => $canvas->id,
        'created_by_user_id' => $owner->id,
        'priority' => 'normal',
    ]);

    $this
        ->actingAs($owner)
        ->from(route('canvases.review', $canvas->public_id))
        ->post(route('review.comment-threads.triage.update', $thread->public_id), [
            'assigned_to_user_id' => $outsider->public_id,
            'priority' => 'high',
        ])
        ->assertRedirect(route('canvases.review', $canvas->public_id))
        ->assertSessionHasErrors('assigned_to_user_id');

    expect($thread->refresh()->assigned_to_user_id)->toBeNull()
        ->and($thread->priority)->toBe('normal');

    $this
        ->actingAs($owner)
        ->from(route('canvases.review', $canvas->public_id))
        ->post(route('review.comment-threads.triage.update', $thread->public_id), [
            'assigned_to_user_id' => null,
            'priority' => 'blocker',
        ])
        ->assertRedirect(route('canvases.review', $canvas->public_id))
        ->assertSessionHasErrors('priority');
});

test('outsider cannot reply to or update another workspace thread', function () {
    [, , $canvas, $owner] = createCommentableCanvas();
    $thread = CommentThread::factory()->create([
        'workspace_id' => $canvas->workspace_id,
        'project_id' => $canvas->project_id,
        'canvas_id' => $canvas->id,
        'created_by_user_id' => $owner->id,
    ]);
    $outsider = User::factory()->create();

    $this
        ->actingAs($outsider)
        ->post(route('review.comment-threads.comments.store', $thread->public_id), [
            'body' => 'No access.',
        ])
        ->assertForbidden();

    $this
        ->actingAs($outsider)
        ->post(route('review.comment-threads.status.update', $thread->public_id), [
            'status' => CommentThread::STATUS_IN_PROGRESS,
        ])
        ->assertForbidden();

    $this
        ->actingAs($outsider)
        ->post(route('review.comment-threads.triage.update', $thread->public_id), [
            'assigned_to_user_id' => null,
            'priority' => 'high',
        ])
        ->assertForbidden();
});

test('archived canvas blocks new replies', function () {
    [, , $canvas, $owner] = createCommentableCanvas();
    $thread = CommentThread::factory()->create([
        'workspace_id' => $canvas->workspace_id,
        'project_id' => $canvas->project_id,
        'canvas_id' => $canvas->id,
        'created_by_user_id' => $owner->id,
    ]);
    $canvas->forceFill([
        'archived_at' => now(),
        'status' => Canvas::STATUS_ARCHIVED,
    ])->save();

    $this
        ->actingAs($owner)
        ->post(route('review.comment-threads.comments.store', $thread->public_id), [
            'body' => 'Too late.',
        ])
        ->assertForbidden();
});
