<?php

use App\Events\CommentCreated;
use App\Events\CommentDeleted;
use App\Events\CommentThreadCreated;
use App\Events\CommentThreadStatusUpdated;
use App\Events\CommentThreadTriageUpdated;
use App\Events\CommentThreadUpdated;
use App\Events\CommentUpdated;
use App\Models\Comment;
use App\Models\CommentThread;

test('thread events derive their presence channel from the persisted thread canvas', function (string $eventClass) {
    [, , $canvas, $owner] = createCommentableCanvas();
    $thread = CommentThread::factory()->create([
        'workspace_id' => $canvas->workspace_id,
        'project_id' => $canvas->project_id,
        'canvas_id' => $canvas->id,
        'created_by_user_id' => $owner->id,
    ])->load('canvas');
    $payload = ['id' => $thread->public_id, 'title' => 'Safe title'];

    $event = new $eventClass($thread, $payload);

    expect($event->broadcastOn())->toHaveCount(1)
        ->and($event->broadcastOn()[0]->name)->toBe('presence-canvas.'.$canvas->public_id)
        // No comment content is broadcast; clients fetch the thread through an authorized endpoint.
        ->and($event->broadcastWith())->toBe(['thread_id' => $thread->public_id])
        ->and(json_encode($event->broadcastWith()))->not->toContain('Safe title');
})->with([
    CommentThreadCreated::class,
    CommentThreadUpdated::class,
    CommentThreadStatusUpdated::class,
    CommentThreadTriageUpdated::class,
]);

test('comment events derive their thread and presence channel from the persisted comment', function (string $eventClass) {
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
    ])->load('thread.canvas');
    $payload = ['id' => $comment->public_id, 'body' => 'Safe body'];

    $event = new $eventClass($comment, $payload);

    expect($event->broadcastOn())->toHaveCount(1)
        ->and($event->broadcastOn()[0]->name)->toBe('presence-canvas.'.$canvas->public_id)
        ->and($event->broadcastWith())->toBe([
            'thread_id' => $thread->public_id,
            'comment_id' => $comment->public_id,
        ])
        ->and(json_encode($event->broadcastWith()))->not->toContain('Safe body');
})->with([
    CommentCreated::class,
    CommentUpdated::class,
    CommentDeleted::class,
]);
