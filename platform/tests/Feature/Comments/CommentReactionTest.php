<?php

use App\Models\Canvas;
use App\Models\CanvasShareLink;
use App\Models\Comment;
use App\Models\CommentReaction;
use App\Models\CommentThread;
use App\Models\WorkspaceMember;
use Illuminate\Support\Facades\Cookie;

function reactionSetup(string $visibility = Comment::VISIBILITY_PUBLIC): array
{
    [$workspace, $project, $canvas, $member, $owner] = createCommentableCanvas(WorkspaceMember::ROLE_MEMBER);
    $thread = CommentThread::factory()->create([
        'workspace_id' => $workspace->id,
        'project_id' => $project->id,
        'canvas_id' => $canvas->id,
        'created_by_user_id' => $owner->id,
        'visibility' => $visibility,
    ]);
    $comment = Comment::factory()->create([
        'workspace_id' => $workspace->id,
        'comment_thread_id' => $thread->id,
        'author_user_id' => $owner->id,
        'body' => 'Looks great.',
        'visibility' => $visibility,
    ]);

    return [$canvas, $thread, $comment, $member, $owner];
}

test('members toggle their own reaction and see per-viewer state without names', function () {
    [, $thread, $comment, $member, $owner] = reactionSetup();

    $this->actingAs($member)->postJson(route('review.comments.reactions.toggle', $comment->public_id), ['emoji' => '👍'])
        ->assertOk()->assertJson(['reacted' => true]);
    $this->actingAs($owner)->postJson(route('review.comments.reactions.toggle', $comment->public_id), ['emoji' => '👍'])
        ->assertOk();

    $this->actingAs($member)
        ->getJson(route('review.comment-threads.show', $thread->public_id))
        ->assertJsonPath('thread.comments.0.reactions', [['emoji' => '👍', 'count' => 2, 'reacted' => true]])
        ->assertDontSee($owner->name.'","reacted');

    // Toggling again removes only this member's reaction.
    $this->actingAs($member)->postJson(route('review.comments.reactions.toggle', $comment->public_id), ['emoji' => '👍'])
        ->assertOk()->assertJson(['reacted' => false]);

    $this->actingAs($member)
        ->getJson(route('review.comment-threads.show', $thread->public_id))
        ->assertJsonPath('thread.comments.0.reactions', [['emoji' => '👍', 'count' => 1, 'reacted' => false]]);
});

test('only the fixed reaction set is accepted', function () {
    [, , $comment, $member] = reactionSetup();

    $this->actingAs($member)->postJson(route('review.comments.reactions.toggle', $comment->public_id), ['emoji' => '<script>'])
        ->assertUnprocessable();
    $this->actingAs($member)->postJson(route('review.comments.reactions.toggle', $comment->public_id), ['emoji' => '💩'])
        ->assertUnprocessable();

    expect(CommentReaction::query()->count())->toBe(0);
});

test('another workspace cannot react', function () {
    [, , $comment] = reactionSetup();

    $this->actingAs(createOutsider())->postJson(route('review.comments.reactions.toggle', $comment->public_id), ['emoji' => '👍'])
        ->assertForbidden();

    expect(CommentReaction::query()->count())->toBe(0);
});

test('guests react to public comments but cannot reach team-only comments', function () {
    [$canvas, , $publicComment, , $owner] = reactionSetup();
    $teamThread = CommentThread::factory()->create([
        'workspace_id' => $canvas->workspace_id,
        'project_id' => $canvas->project_id,
        'canvas_id' => $canvas->id,
        'created_by_user_id' => $owner->id,
        'visibility' => CommentThread::VISIBILITY_TEAM,
    ]);
    $teamComment = Comment::factory()->create([
        'workspace_id' => $canvas->workspace_id,
        'comment_thread_id' => $teamThread->id,
        'author_user_id' => $owner->id,
        'visibility' => Comment::VISIBILITY_TEAM,
    ]);
    $canvas->forceFill(['guest_access_mode' => Canvas::GUEST_ACCESS_LINK, 'guest_commenting_enabled' => true, 'status' => Canvas::STATUS_ACTIVE])->save();
    CanvasShareLink::query()->create(['canvas_id' => $canvas->id, 'token_hash' => hash('sha256', 'react-guest'), 'created_by_user_id' => $owner->id]);

    $this->post('/guest/c/react-guest/identify', ['name' => 'Client'])->assertRedirect();
    $cookie = 'canvascue_guest_'.$canvas->public_id;
    // JSON test requests only carry cookies with credentials enabled (browsers send them same-origin).
    $this->withCredentials()->withCookie($cookie, Cookie::queued($cookie)->getValue());

    $this->postJson("/guest/c/react-guest/comments/{$publicComment->public_id}/reactions", ['emoji' => '🎉'])
        ->assertOk()->assertJson(['reacted' => true]);
    $this->postJson("/guest/c/react-guest/comments/{$teamComment->public_id}/reactions", ['emoji' => '🎉'])
        ->assertNotFound();

    expect(CommentReaction::query()->where('comment_id', $publicComment->id)->whereNotNull('guest_identity_id')->count())->toBe(1)
        ->and(CommentReaction::query()->where('comment_id', $teamComment->id)->count())->toBe(0);
});
