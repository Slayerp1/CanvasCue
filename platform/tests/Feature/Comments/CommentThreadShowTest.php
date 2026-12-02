<?php

use App\Domain\Comments\Actions\CreateCommentThread;
use App\Events\CommentThreadCreated;
use App\Models\Comment;
use App\Models\CommentThread;
use App\Models\Project;
use App\Models\User;
use App\Models\WorkspaceMember;
use Illuminate\Support\Facades\Event;

function threadForShow(): array
{
    [$workspace, $project, $canvas, $member, $owner] = createCommentableCanvas(WorkspaceMember::ROLE_MEMBER);
    $thread = CommentThread::factory()->create([
        'workspace_id' => $workspace->id,
        'project_id' => $project->id,
        'canvas_id' => $canvas->id,
        'created_by_user_id' => $owner->id,
        'visibility' => CommentThread::VISIBILITY_TEAM,
    ]);
    Comment::factory()->create([
        'workspace_id' => $workspace->id,
        'comment_thread_id' => $thread->id,
        'author_user_id' => $member->id,
        'body' => 'Confidential team note.',
        'visibility' => Comment::VISIBILITY_TEAM,
    ]);

    return [$thread, $member, $owner, $project];
}

test('members fetch a single thread with their own permissions for realtime refreshes', function () {
    [$thread, $member] = threadForShow();

    $this->actingAs($member)
        ->getJson(route('review.comment-threads.show', $thread->public_id))
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('thread.id', $thread->public_id)
        ->assertJsonPath('thread.number', 1)
        ->assertJsonPath('thread.comments.0.body', 'Confidential team note.')
        ->assertJsonPath('thread.comments.0.canUpdate', true);
});

test('another workspace cannot fetch the thread', function () {
    [$thread] = threadForShow();

    $this->actingAs(createOutsider())
        ->getJson(route('review.comment-threads.show', $thread->public_id))
        ->assertForbidden()
        ->assertDontSee('Confidential team note.');
});

test('a member removed from a restricted project can no longer fetch the thread', function () {
    [$thread, $member, $owner, $project] = threadForShow();
    $project->forceFill(['visibility' => Project::VISIBILITY_RESTRICTED])->save();
    $project->members()->sync([$owner->id]);

    $this->actingAs($member)
        ->getJson(route('review.comment-threads.show', $thread->public_id))
        ->assertForbidden()
        ->assertDontSee('Confidential team note.');
});

test('signed-out visitors cannot fetch threads', function () {
    [$thread] = threadForShow();

    $this->getJson(route('review.comment-threads.show', $thread->public_id))->assertUnauthorized();
});

test('broadcast thread events carry no comment content', function () {
    Event::fake([CommentThreadCreated::class]);
    [, , $canvas, $member] = createCommentableCanvas();

    app(CreateCommentThread::class)->handle(
        $canvas,
        User::query()->findOrFail($member->id),
        ['normalized' => ['x' => 0.5, 'y' => 0.5], 'viewport' => ['width' => 1000, 'height' => 800]],
        'Secret launch date is March 3.',
    );

    Event::assertDispatched(CommentThreadCreated::class, function (CommentThreadCreated $event): bool {
        $broadcast = json_encode($event->broadcastWith());

        return $broadcast === json_encode(['thread_id' => $event->thread->public_id])
            && ! str_contains($broadcast, 'Secret launch date');
    });
});
