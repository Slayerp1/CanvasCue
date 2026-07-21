<?php

use App\Models\Canvas;
use App\Models\CommentThread;
use App\Models\User;
use App\Models\WorkspaceMember;
use Illuminate\Support\Facades\Gate;

test('workspace members and reviewers can create comment threads on active canvases', function (string $role) {
    [, , $canvas, $user] = createCommentableCanvas($role);

    expect(Gate::forUser($user)->allows('create', [CommentThread::class, $canvas]))->toBeTrue();
})->with([
    WorkspaceMember::ROLE_OWNER,
    WorkspaceMember::ROLE_ADMIN,
    WorkspaceMember::ROLE_MEMBER,
    WorkspaceMember::ROLE_REVIEWER,
]);

test('outsider cannot create or view comment threads in another workspace', function () {
    [, , $canvas] = createCommentableCanvas();
    $thread = CommentThread::factory()->create([
        'workspace_id' => $canvas->workspace_id,
        'project_id' => $canvas->project_id,
        'canvas_id' => $canvas->id,
    ]);
    $outsider = User::factory()->create();

    expect(Gate::forUser($outsider)->denies('create', [CommentThread::class, $canvas]))->toBeTrue()
        ->and(Gate::forUser($outsider)->denies('view', $thread))->toBeTrue();
});

test('archived canvas or project blocks creating and replying to threads', function () {
    [, $project, $canvas, $owner] = createCommentableCanvas();
    $thread = CommentThread::factory()->create([
        'workspace_id' => $canvas->workspace_id,
        'project_id' => $canvas->project_id,
        'canvas_id' => $canvas->id,
    ]);

    $canvas->forceFill(['archived_at' => now(), 'status' => Canvas::STATUS_ARCHIVED])->save();

    expect(Gate::forUser($owner)->denies('create', [CommentThread::class, $canvas->refresh()]))->toBeTrue()
        ->and(Gate::forUser($owner)->denies('reply', $thread->refresh()))->toBeTrue();

    $canvas->forceFill(['archived_at' => null, 'status' => Canvas::STATUS_ACTIVE])->save();
    $project->forceFill(['archived_at' => now()])->save();

    expect(Gate::forUser($owner)->denies('create', [CommentThread::class, $canvas->refresh()]))->toBeTrue()
        ->and(Gate::forUser($owner)->denies('reply', $thread->refresh()))->toBeTrue();
});

test('thread creator or canvas manager can update a comment thread', function () {
    [, , $canvas, $reviewer, $owner] = createCommentableCanvas(WorkspaceMember::ROLE_REVIEWER);
    $thread = CommentThread::factory()->create([
        'workspace_id' => $canvas->workspace_id,
        'project_id' => $canvas->project_id,
        'canvas_id' => $canvas->id,
        'created_by_user_id' => $reviewer->id,
    ]);
    $otherReviewer = User::factory()->create();
    $canvas->workspace->members()->create([
        'user_id' => $otherReviewer->id,
        'role' => WorkspaceMember::ROLE_REVIEWER,
        'joined_at' => now(),
    ]);

    expect(Gate::forUser($reviewer)->allows('update', $thread))->toBeTrue()
        ->and(Gate::forUser($owner)->allows('update', $thread))->toBeTrue()
        ->and(Gate::forUser($otherReviewer)->denies('update', $thread))->toBeTrue();
});
