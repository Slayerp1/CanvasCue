<?php

use App\Models\Canvas;
use App\Models\Comment;
use App\Models\CommentThread;
use App\Models\User;
use App\Models\WorkspaceMember;
use Inertia\Testing\AssertableInertia;

function validAnchorPayload(): array
{
    return [
        'normalized' => ['x' => 0.42, 'y' => 0.37],
        'viewport' => ['width' => 1440, 'height' => 900],
        'route' => ['path' => '/bridge-target', 'title' => 'Bridge Target Fixture'],
        'scroll' => ['x' => 0, 'y' => 240],
    ];
}

test('authorized workspace user can persist a draft anchor as a comment thread', function (string $role) {
    [, , $canvas, $user] = createCommentableCanvas($role);

    $this
        ->actingAs($user)
        ->from(route('canvases.review', $canvas->public_id))
        ->post(route('canvases.review.comment-threads.store', $canvas->public_id), [
            'title' => 'Hero copy',
            'body' => 'Move this copy above the fold.',
            'anchor' => validAnchorPayload(),
        ])
        ->assertRedirect(route('canvases.review', $canvas->public_id))
        ->assertSessionHas('status', 'comment-thread-created');

    $thread = CommentThread::query()->with('comments')->firstOrFail();

    expect($thread->workspace_id)->toBe($canvas->workspace_id)
        ->and($thread->project_id)->toBe($canvas->project_id)
        ->and($thread->canvas_id)->toBe($canvas->id)
        ->and($thread->created_by_user_id)->toBe($user->id)
        ->and($thread->title)->toBe('Hero copy')
        ->and($thread->anchor['normalized']['x'])->toBe(0.42)
        ->and($thread->comments)->toHaveCount(1)
        ->and($thread->comments->first()->body)->toBe('Move this copy above the fold.');

    $this->assertDatabaseHas('activities', [
        'workspace_id' => $canvas->workspace_id,
        'actor_user_id' => $user->id,
        'event_type' => 'comment_thread.created',
    ]);

    $this->assertDatabaseMissing('activities', [
        'properties' => 'Move this copy above the fold.',
    ]);
})->with([
    WorkspaceMember::ROLE_OWNER,
    WorkspaceMember::ROLE_REVIEWER,
]);

test('initial comment mentions create records and notify mentioned workspace users', function () {
    [, , $canvas, $owner] = createCommentableCanvas();
    $mentioned = User::factory()->create([
        'name' => 'Mentioned Reviewer',
        'email' => 'mentioned.reviewer@example.com',
    ]);
    $outsider = User::factory()->create([
        'name' => 'Outside Reviewer',
        'email' => 'outside.reviewer@example.com',
    ]);
    WorkspaceMember::query()->create([
        'workspace_id' => $canvas->workspace_id,
        'user_id' => $mentioned->id,
        'role' => WorkspaceMember::ROLE_REVIEWER,
        'joined_at' => now(),
    ]);

    $this
        ->actingAs($owner)
        ->from(route('canvases.review', $canvas->public_id))
        ->post(route('canvases.review.comment-threads.store', $canvas->public_id), [
            'title' => 'Mentioned copy',
            'body' => 'Please review this @mentioned.reviewer and @outside.reviewer',
            'anchor' => validAnchorPayload(),
        ])
        ->assertRedirect(route('canvases.review', $canvas->public_id));

    $thread = CommentThread::query()->with('comments')->firstOrFail();
    $comment = $thread->comments->first();

    $this->assertDatabaseHas('comment_mentions', [
        'workspace_id' => $canvas->workspace_id,
        'comment_id' => $comment->id,
        'mentioned_user_id' => $mentioned->id,
        'created_by_user_id' => $owner->id,
        'token' => 'mentioned.reviewer',
    ]);

    $this->assertDatabaseMissing('comment_mentions', [
        'mentioned_user_id' => $outsider->id,
    ]);

    $notification = $mentioned->notifications()->first();

    expect($notification)->not->toBeNull()
        ->and($notification->data['event_type'])->toBe('comment.mentioned')
        ->and($notification->data['thread_public_id'])->toBe($thread->public_id)
        ->and($notification->data['properties']['comment_public_id'])->toBe($comment->public_id);
});

test('review page exposes safe mention suggestions for workspace members', function () {
    [, , $canvas, $owner] = createCommentableCanvas();
    $member = User::factory()->create([
        'name' => 'Design Reviewer',
        'email' => 'design.reviewer@example.com',
    ]);
    WorkspaceMember::query()->create([
        'workspace_id' => $canvas->workspace_id,
        'user_id' => $member->id,
        'role' => WorkspaceMember::ROLE_REVIEWER,
        'joined_at' => now(),
    ]);

    $this
        ->actingAs($owner)
        ->get(route('canvases.review', $canvas->public_id))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('canvas.review.mentionSuggestions.0.id', $owner->public_id)
            ->where('canvas.review.mentionSuggestions.1.id', $member->public_id)
            ->where('canvas.review.mentionSuggestions.1.name', 'Design Reviewer')
            ->where('canvas.review.mentionSuggestions.1.token', 'design.reviewer')
            ->missing('canvas.review.mentionSuggestions.1.email')
        );
});

test('review page counts persisted comment threads', function () {
    [, , $canvas, $owner] = createCommentableCanvas();
    CommentThread::factory()->create([
        'workspace_id' => $canvas->workspace_id,
        'project_id' => $canvas->project_id,
        'canvas_id' => $canvas->id,
        'status' => CommentThread::STATUS_OPEN,
    ]);
    CommentThread::factory()->create([
        'workspace_id' => $canvas->workspace_id,
        'project_id' => $canvas->project_id,
        'canvas_id' => $canvas->id,
        'status' => CommentThread::STATUS_IN_PROGRESS,
    ]);

    $this
        ->actingAs($owner)
        ->get(route('canvases.review', $canvas->public_id))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('canvas.review.counts.totalThreads', 2)
            ->where('canvas.review.counts.active', 1)
            ->where('canvas.review.counts.inProgress', 1)
        );
});

test('review page lists persisted comment threads with anchor and first comment preview', function () {
    [, , $canvas, $owner] = createCommentableCanvas();
    $thread = CommentThread::factory()->create([
        'workspace_id' => $canvas->workspace_id,
        'project_id' => $canvas->project_id,
        'canvas_id' => $canvas->id,
        'created_by_user_id' => $owner->id,
        'title' => 'Hero copy',
        'status' => CommentThread::STATUS_OPEN,
        'anchor' => [
            'schemaVersion' => 1,
            'strategy' => 'viewport_normalized',
            'normalized' => ['x' => 0.42, 'y' => 0.37],
            'viewport' => ['width' => 1440, 'height' => 900],
            'route' => ['path' => '/bridge-target', 'title' => 'Bridge Target Fixture'],
            'scroll' => ['x' => 0, 'y' => 240],
        ],
    ]);
    Comment::factory()->create([
        'workspace_id' => $canvas->workspace_id,
        'comment_thread_id' => $thread->id,
        'author_user_id' => $owner->id,
        'body' => 'Move this copy above the fold.',
    ]);

    $this
        ->actingAs($owner)
        ->get(route('canvases.review', $canvas->public_id))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('canvas.review.threads.0.id', $thread->public_id)
            ->where('canvas.review.threads.0.title', 'Hero copy')
            ->where('canvas.review.threads.0.status', CommentThread::STATUS_OPEN)
            ->where('canvas.review.threads.0.creator.name', $owner->name)
            ->where('canvas.review.threads.0.anchor.normalized.x', 0.42)
            ->where('canvas.review.threads.0.anchor.route.path', '/bridge-target')
            ->where('canvas.review.threads.0.anchor.scroll.y', 240)
            ->where('canvas.review.threads.0.firstComment.body', 'Move this copy above the fold.')
            ->where('canvas.review.threads.0.firstComment.authorName', $owner->name)
        );
});

test('review page filters persisted comment threads by status', function () {
    [, , $canvas, $owner] = createCommentableCanvas();
    CommentThread::factory()->create([
        'workspace_id' => $canvas->workspace_id,
        'project_id' => $canvas->project_id,
        'canvas_id' => $canvas->id,
        'created_by_user_id' => $owner->id,
        'title' => 'Active thread',
        'status' => CommentThread::STATUS_OPEN,
    ]);
    CommentThread::factory()->create([
        'workspace_id' => $canvas->workspace_id,
        'project_id' => $canvas->project_id,
        'canvas_id' => $canvas->id,
        'created_by_user_id' => $owner->id,
        'title' => 'Resolved thread',
        'status' => CommentThread::STATUS_RESOLVED,
    ]);

    $this
        ->actingAs($owner)
        ->get(route('canvases.review', [
            'canvas' => $canvas->public_id,
            'thread_filter' => CommentThread::STATUS_RESOLVED,
        ]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('canvas.review.threadFilter', CommentThread::STATUS_RESOLVED)
            ->where('canvas.review.counts.totalThreads', 2)
            ->where('canvas.review.threads.0.title', 'Resolved thread')
            ->missing('canvas.review.threads.1')
        );
});

test('review page ignores unsupported thread filters', function () {
    [, , $canvas, $owner] = createCommentableCanvas();
    CommentThread::factory()->count(2)->create([
        'workspace_id' => $canvas->workspace_id,
        'project_id' => $canvas->project_id,
        'canvas_id' => $canvas->id,
        'created_by_user_id' => $owner->id,
    ]);

    $this
        ->actingAs($owner)
        ->get(route('canvases.review', [
            'canvas' => $canvas->public_id,
            'thread_filter' => 'not-a-status',
        ]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('canvas.review.threadFilter', 'all')
            ->has('canvas.review.threads', 2)
        );
});

test('review page accepts only same canvas thread deep links', function () {
    [, , $canvas, $owner] = createCommentableCanvas();
    $thread = CommentThread::factory()->create([
        'workspace_id' => $canvas->workspace_id,
        'project_id' => $canvas->project_id,
        'canvas_id' => $canvas->id,
        'created_by_user_id' => $owner->id,
    ]);
    [, , $otherCanvas] = createCommentableCanvas();
    $otherThread = CommentThread::factory()->create([
        'workspace_id' => $otherCanvas->workspace_id,
        'project_id' => $otherCanvas->project_id,
        'canvas_id' => $otherCanvas->id,
    ]);

    $this
        ->actingAs($owner)
        ->get(route('canvases.review', [
            'canvas' => $canvas->public_id,
            'thread' => $thread->public_id,
        ]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('canvas.review.highlightedThreadId', $thread->public_id)
        );

    $this
        ->actingAs($owner)
        ->get(route('canvases.review', [
            'canvas' => $canvas->public_id,
            'thread' => $otherThread->public_id,
        ]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('canvas.review.highlightedThreadId', null)
        );
});

test('review page sorts persisted comment threads', function () {
    [, , $canvas, $owner] = createCommentableCanvas();
    CommentThread::factory()->create([
        'workspace_id' => $canvas->workspace_id,
        'project_id' => $canvas->project_id,
        'canvas_id' => $canvas->id,
        'created_by_user_id' => $owner->id,
        'title' => 'Low old',
        'priority' => 'low',
        'created_at' => now()->subHour(),
    ]);
    CommentThread::factory()->create([
        'workspace_id' => $canvas->workspace_id,
        'project_id' => $canvas->project_id,
        'canvas_id' => $canvas->id,
        'created_by_user_id' => $owner->id,
        'title' => 'Urgent new',
        'priority' => 'urgent',
        'created_at' => now(),
    ]);

    $this
        ->actingAs($owner)
        ->get(route('canvases.review', [
            'canvas' => $canvas->public_id,
            'thread_sort' => 'oldest',
        ]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('canvas.review.threadSort', 'oldest')
            ->where('canvas.review.threads.0.title', 'Low old')
        );

    $this
        ->actingAs($owner)
        ->get(route('canvases.review', [
            'canvas' => $canvas->public_id,
            'thread_sort' => 'priority',
        ]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('canvas.review.threadSort', 'priority')
            ->where('canvas.review.threads.0.title', 'Urgent new')
        );
});

test('review page ignores unsupported thread sorts', function () {
    [, , $canvas, $owner] = createCommentableCanvas();

    $this
        ->actingAs($owner)
        ->get(route('canvases.review', [
            'canvas' => $canvas->public_id,
            'thread_sort' => 'random',
        ]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('canvas.review.threadSort', 'latest')
        );
});

test('comment thread persistence validates body and anchor payload', function () {
    [, , $canvas, $owner] = createCommentableCanvas();

    $this
        ->actingAs($owner)
        ->from(route('canvases.review', $canvas->public_id))
        ->post(route('canvases.review.comment-threads.store', $canvas->public_id), [
            'body' => '',
            'anchor' => [
                'normalized' => ['x' => 2, 'y' => 0.5],
                'viewport' => ['width' => 0, 'height' => 900],
            ],
        ])
        ->assertRedirect(route('canvases.review', $canvas->public_id))
        ->assertSessionHasErrors(['body', 'anchor.normalized.x', 'anchor.viewport.width']);
});

test('outsider and archived canvases cannot persist comment threads', function () {
    [, , $canvas, $owner] = createCommentableCanvas();
    $outsider = User::factory()->create();

    $this
        ->actingAs($outsider)
        ->post(route('canvases.review.comment-threads.store', $canvas->public_id), [
            'body' => 'Please check.',
            'anchor' => validAnchorPayload(),
        ])
        ->assertForbidden();

    $canvas->forceFill([
        'archived_at' => now(),
        'status' => Canvas::STATUS_ARCHIVED,
    ])->save();

    $this
        ->actingAs($owner)
        ->post(route('canvases.review.comment-threads.store', $canvas->public_id), [
            'body' => 'Please check.',
            'anchor' => validAnchorPayload(),
        ])
        ->assertForbidden();
});
