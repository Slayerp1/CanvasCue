<?php

use App\Models\Canvas;
use App\Models\Comment;
use App\Models\CommentThread;
use App\Models\User;
use App\Models\WorkspaceLabel;
use App\Models\WorkspaceMember;

test('authorized workspace user can reply to a comment thread', function () {
    [, , $canvas, $reviewer, $owner] = createCommentableCanvas(WorkspaceMember::ROLE_MEMBER);
    $mentioned = User::factory()->create([
        'name' => 'Mention Target',
        'email' => 'mention.target@example.com',
    ]);
    WorkspaceMember::query()->create([
        'workspace_id' => $canvas->workspace_id,
        'user_id' => $mentioned->id,
        'role' => WorkspaceMember::ROLE_MEMBER,
        'joined_at' => now(),
    ]);
    $thread = CommentThread::factory()->create([
        'workspace_id' => $canvas->workspace_id,
        'project_id' => $canvas->project_id,
        'canvas_id' => $canvas->id,
        'created_by_user_id' => $owner->id,
    ]);

    $this
        ->actingAs($reviewer)
        ->post(route('review.comment-threads.comments.store', $thread->public_id), [
            'body' => 'I can confirm this needs to move. @mention.target',
        ])
        ->assertRedirect()
        ->assertSessionHas('status', 'comment-reply-created');

    $this->assertDatabaseHas('comments', [
        'workspace_id' => $canvas->workspace_id,
        'comment_thread_id' => $thread->id,
        'author_user_id' => $reviewer->id,
        'body' => 'I can confirm this needs to move. @mention.target',
    ]);

    $comment = Comment::query()->where('author_user_id', $reviewer->id)->latest('id')->firstOrFail();

    $this->assertDatabaseHas('comment_mentions', [
        'workspace_id' => $canvas->workspace_id,
        'comment_id' => $comment->id,
        'mentioned_user_id' => $mentioned->id,
        'created_by_user_id' => $reviewer->id,
        'token' => 'mention.target',
    ]);

    $this->assertDatabaseHas('activities', [
        'workspace_id' => $canvas->workspace_id,
        'actor_user_id' => $reviewer->id,
        'event_type' => 'comment.created',
    ]);

    $notification = $owner->notifications()->first();

    expect($notification)->not->toBeNull()
        ->and($notification->data['event_type'])->toBe('comment.created')
        ->and($notification->data['thread_public_id'])->toBe($thread->public_id)
        ->and($notification->data['actor_public_id'])->toBe($reviewer->public_id)
        ->and($notification->data['properties']['comment_public_id'])->not->toBeEmpty()
        ->and($notification->data)->not->toHaveKey('body');

    expect($mentioned->notifications()->where('data->event_type', 'comment.created')->exists())->toBeTrue();
});

test('comment author can edit and delete their own comment', function () {
    [, , $canvas, $owner] = createCommentableCanvas();
    $thread = CommentThread::factory()->create([
        'workspace_id' => $canvas->workspace_id,
        'project_id' => $canvas->project_id,
        'canvas_id' => $canvas->id,
        'created_by_user_id' => $owner->id,
    ]);
    $comment = Comment::factory()->create([
        'workspace_id' => $canvas->workspace_id,
        'comment_thread_id' => $thread->id,
        'author_user_id' => $owner->id,
        'body' => 'Original body.',
    ]);

    $this
        ->actingAs($owner)
        ->patch(route('review.comments.update', $comment->public_id), [
            'body' => 'Updated body.',
        ])
        ->assertRedirect()
        ->assertSessionHas('status', 'comment-updated');

    expect($comment->refresh()->body)->toBe('Updated body.')
        ->and($comment->edited_at)->not->toBeNull();

    $this->assertDatabaseHas('activities', [
        'workspace_id' => $canvas->workspace_id,
        'actor_user_id' => $owner->id,
        'event_type' => 'comment.updated',
    ]);

    $this
        ->actingAs($owner)
        ->delete(route('review.comments.delete', $comment->public_id))
        ->assertRedirect()
        ->assertSessionHas('status', 'comment-deleted');

    expect($comment->refresh()->body)->toBe('')
        ->and($comment->deleted_at)->not->toBeNull()
        ->and($comment->metadata['deleted_by_user_id'])->toBe($owner->id);

    $this->assertDatabaseHas('activities', [
        'workspace_id' => $canvas->workspace_id,
        'actor_user_id' => $owner->id,
        'event_type' => 'comment.deleted',
    ]);

    $this->assertDatabaseMissing('activities', [
        'properties' => 'Updated body.',
    ]);
});

test('canvas manager can edit and delete another users comment', function () {
    [, , $canvas, $reviewer, $owner] = createCommentableCanvas(WorkspaceMember::ROLE_MEMBER);
    $thread = CommentThread::factory()->create([
        'workspace_id' => $canvas->workspace_id,
        'project_id' => $canvas->project_id,
        'canvas_id' => $canvas->id,
        'created_by_user_id' => $reviewer->id,
    ]);
    $comment = Comment::factory()->create([
        'workspace_id' => $canvas->workspace_id,
        'comment_thread_id' => $thread->id,
        'author_user_id' => $reviewer->id,
        'body' => 'Reviewer copy.',
    ]);

    $this
        ->actingAs($owner)
        ->patch(route('review.comments.update', $comment->public_id), [
            'body' => 'Manager edit.',
        ])
        ->assertRedirect();

    expect($comment->refresh()->body)->toBe('Manager edit.');

    $this
        ->actingAs($owner)
        ->delete(route('review.comments.delete', $comment->public_id))
        ->assertRedirect();

    expect($comment->refresh()->deleted_at)->not->toBeNull();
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

test('review page serializes edited and deleted comment state safely', function () {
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
        'body' => 'Edited body.',
        'edited_at' => now(),
    ]);
    Comment::factory()->create([
        'workspace_id' => $canvas->workspace_id,
        'comment_thread_id' => $thread->id,
        'author_user_id' => $owner->id,
        'body' => '',
        'deleted_at' => now(),
        'metadata' => [
            'kind' => 'thread_reply',
            'deleted_by_user_id' => $owner->id,
        ],
    ]);

    $this
        ->actingAs($owner)
        ->get(route('canvases.review', $canvas->public_id))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('canvas.review.threads.0.comments.0.body', 'Edited body.')
            ->where('canvas.review.threads.0.comments.0.isDeleted', false)
            ->where('canvas.review.threads.0.comments.0.canUpdate', true)
            ->where('canvas.review.threads.0.comments.1.body', 'This comment was deleted.')
            ->where('canvas.review.threads.0.comments.1.isDeleted', true)
            ->where('canvas.review.threads.0.comments.1.canUpdate', false)
            ->where('canvas.review.threads.0.comments.1.canDelete', false)
        );
});

test('thread creator can move thread through supported statuses', function () {
    [, , $canvas, $owner] = createCommentableCanvas();
    $assignee = User::factory()->create(['name' => 'Status Watcher']);
    WorkspaceMember::query()->create([
        'workspace_id' => $canvas->workspace_id,
        'user_id' => $assignee->id,
        'role' => WorkspaceMember::ROLE_MEMBER,
        'joined_at' => now(),
    ]);
    $thread = CommentThread::factory()->create([
        'workspace_id' => $canvas->workspace_id,
        'project_id' => $canvas->project_id,
        'canvas_id' => $canvas->id,
        'created_by_user_id' => $owner->id,
        'assigned_to_user_id' => $assignee->id,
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

    $this->assertDatabaseHas('activities', [
        'workspace_id' => $canvas->workspace_id,
        'actor_user_id' => $owner->id,
        'event_type' => 'comment_thread.status_updated',
    ]);

    $notification = $assignee->notifications()->first();

    expect($notification)->not->toBeNull()
        ->and($notification->data['event_type'])->toBe('comment_thread.status_updated')
        ->and($notification->data['thread_public_id'])->toBe($thread->public_id)
        ->and($notification->data['properties']['previous_status'])->toBe(CommentThread::STATUS_OPEN)
        ->and($notification->data['properties']['status'])->toBe(CommentThread::STATUS_IN_PROGRESS);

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
        'role' => WorkspaceMember::ROLE_MEMBER,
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

    $this->assertDatabaseHas('activities', [
        'workspace_id' => $canvas->workspace_id,
        'actor_user_id' => $owner->id,
        'event_type' => 'comment_thread.triage_updated',
    ]);

    $notification = $assignee->notifications()->first();

    expect($notification)->not->toBeNull()
        ->and($notification->data['event_type'])->toBe('comment_thread.triage_updated')
        ->and($notification->data['thread_public_id'])->toBe($thread->public_id)
        ->and($notification->data['properties']['assignee_public_id'])->toBe($assignee->public_id)
        ->and($notification->data['properties']['priority'])->toBe('urgent');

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
    $outsider = createOutsider();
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

test('new labels keep the colour chosen when they are created; unknown colours are rejected', function () {
    [, , $canvas, $owner] = createCommentableCanvas();
    $thread = CommentThread::factory()->create([
        'workspace_id' => $canvas->workspace_id,
        'project_id' => $canvas->project_id,
        'canvas_id' => $canvas->id,
        'created_by_user_id' => $owner->id,
    ]);
    WorkspaceLabel::query()->create(['workspace_id' => $canvas->workspace_id, 'name' => 'Copy', 'color' => '#bae6fd']);

    $this
        ->actingAs($owner)
        ->post(route('review.comment-threads.triage.update', $thread->public_id), [
            'priority' => 'normal',
            'labels' => ['Copy', 'Image update'],
            'label_colors' => ['Copy' => '#fecaca', 'Image update' => '#fbcfe8'],
        ])
        ->assertSessionHasNoErrors();

    expect($thread->refresh()->labels)->toBe(['Copy', 'Image update'])
        ->and(WorkspaceLabel::query()->where('name', 'Image update')->value('color'))->toBe('#fbcfe8')
        // An existing label keeps its colour.
        ->and(WorkspaceLabel::query()->where('name', 'Copy')->value('color'))->toBe('#bae6fd');

    $this
        ->actingAs($owner)
        ->post(route('review.comment-threads.triage.update', $thread->public_id), [
            'priority' => 'normal',
            'labels' => ['Odd'],
            'label_colors' => ['Odd' => 'red; background:url(x)'],
        ])
        ->assertSessionHasErrors('label_colors.Odd');

    expect(WorkspaceLabel::query()->where('name', 'Odd')->exists())->toBeFalse();
});

test('outsider cannot reply to or update another workspace thread', function () {
    [, , $canvas, $owner] = createCommentableCanvas();
    $thread = CommentThread::factory()->create([
        'workspace_id' => $canvas->workspace_id,
        'project_id' => $canvas->project_id,
        'canvas_id' => $canvas->id,
        'created_by_user_id' => $owner->id,
    ]);
    $outsider = createOutsider();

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

test('outsider cannot edit or delete another workspace comment', function () {
    [, , $canvas, $owner] = createCommentableCanvas();
    $thread = CommentThread::factory()->create([
        'workspace_id' => $canvas->workspace_id,
        'project_id' => $canvas->project_id,
        'canvas_id' => $canvas->id,
        'created_by_user_id' => $owner->id,
    ]);
    $comment = Comment::factory()->create([
        'workspace_id' => $canvas->workspace_id,
        'comment_thread_id' => $thread->id,
        'author_user_id' => $owner->id,
    ]);
    $outsider = createOutsider();

    $this
        ->actingAs($outsider)
        ->patch(route('review.comments.update', $comment->public_id), [
            'body' => 'No access.',
        ])
        ->assertForbidden();

    $this
        ->actingAs($outsider)
        ->delete(route('review.comments.delete', $comment->public_id))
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
