<?php

use App\Models\Activity;
use App\Models\Canvas;
use App\Models\CanvasShareLink;
use App\Models\Comment;
use App\Models\CommentThread;
use App\Models\GuestIdentity;
use Illuminate\Support\Facades\Cookie;
use Inertia\Testing\AssertableInertia as Assert;

function createGuestEditableCanvas(string $token): array
{
    [, , $canvas, $member, $owner] = createCommentableCanvas();
    $canvas->forceFill([
        'guest_access_mode' => Canvas::GUEST_ACCESS_LINK,
        'guest_commenting_enabled' => true,
    ])->save();

    CanvasShareLink::query()->create([
        'canvas_id' => $canvas->id,
        'token_hash' => hash('sha256', $token),
        'created_by_user_id' => $owner->id,
    ]);

    return [$canvas, $member];
}

function guestEditAnchor(): array
{
    return [
        'normalized' => ['x' => 0.3, 'y' => 0.3],
        'viewport' => ['width' => 1280, 'height' => 800],
        'route' => ['path' => '/', 'title' => 'Home'],
        'scroll' => ['x' => 0, 'y' => 0],
    ];
}

/**
 * Identify as a guest in the current test client and post one thread. Returns the guest's initial comment.
 */
function identifyGuestAndComment($test, Canvas $canvas, string $token, string $name, string $body): Comment
{
    $test->post("/guest/c/{$token}/identify", ['name' => $name])->assertRedirect();
    $cookieName = 'canvascue_guest_'.$canvas->public_id;
    $test->withCookie($cookieName, Cookie::queued($cookieName)->getValue());

    $test->post("/guest/c/{$token}/threads", [
        'body' => $body,
        'canvas_version_id' => $canvas->versions()->firstOrFail()->public_id,
        'anchor' => guestEditAnchor(),
    ])->assertRedirect();

    return Comment::query()->where('body', $body)->sole();
}

test('a guest can edit their own comment and the change is audited', function () {
    [$canvas] = createGuestEditableCanvas('guest-edit-token');
    $comment = identifyGuestAndComment($this, $canvas, 'guest-edit-token', 'Client Reviewer', 'Original guest wording.');

    $this->patch("/guest/c/guest-edit-token/comments/{$comment->public_id}", ['body' => 'Corrected guest wording.'])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $comment->refresh();
    expect($comment->body)->toBe('Corrected guest wording.')
        ->and($comment->edited_at)->not->toBeNull();

    $activity = Activity::query()->where('event_type', 'comment.updated')->sole();
    expect($activity->guest_identity_id)->toBe($comment->guest_identity_id)
        ->and(json_encode($activity->properties))->not->toContain('Corrected guest wording.');
});

test('a guest can delete their own comment and it becomes a placeholder', function () {
    [$canvas] = createGuestEditableCanvas('guest-delete-token');
    $comment = identifyGuestAndComment($this, $canvas, 'guest-delete-token', 'Client Reviewer', 'Guest comment to remove.');

    $this->delete("/guest/c/guest-delete-token/comments/{$comment->public_id}")->assertRedirect();

    $comment->refresh();
    expect($comment->deleted_at)->not->toBeNull()
        ->and($comment->body)->toBe('')
        ->and($comment->metadata['deleted_by_guest_identity_id'])->toBe($comment->guest_identity_id)
        ->and($comment->metadata)->not->toHaveKey('deleted_by_user_id');
    expect(Activity::query()->where('event_type', 'comment.deleted')->count())->toBe(1);
});

test('the guest review payload marks only the guest\'s own comments as editable', function () {
    [$canvas, $member] = createGuestEditableCanvas('guest-payload-token');
    $comment = identifyGuestAndComment($this, $canvas, 'guest-payload-token', 'Client Reviewer', 'My own feedback.');
    $thread = $comment->thread;

    Comment::factory()->create([
        'workspace_id' => $canvas->workspace_id,
        'comment_thread_id' => $thread->id,
        'author_user_id' => $member->id,
        'body' => 'Member reply.',
        'visibility' => Comment::VISIBILITY_PUBLIC,
    ]);

    $this->get('/guest/c/guest-payload-token')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('canvas.review.threads.0.comments.0.body', 'My own feedback.')
            ->where('canvas.review.threads.0.comments.0.canUpdate', true)
            ->where('canvas.review.threads.0.comments.0.canDelete', true)
            ->where('canvas.review.threads.0.comments.1.body', 'Member reply.')
            ->where('canvas.review.threads.0.comments.1.canUpdate', false)
            ->where('canvas.review.threads.0.comments.1.canDelete', false));
});

test('a guest cannot edit or delete another guest\'s comment', function () {
    [$canvas] = createGuestEditableCanvas('two-guests-token');
    $first = identifyGuestAndComment($this, $canvas, 'two-guests-token', 'First Client', 'First guest feedback.');

    $this->flushSession();
    $this->withCookie('canvascue_guest_'.$canvas->public_id, '');
    identifyGuestAndComment($this, $canvas, 'two-guests-token', 'Second Client', 'Second guest feedback.');
    expect(GuestIdentity::query()->count())->toBe(2);

    $this->patch("/guest/c/two-guests-token/comments/{$first->public_id}", ['body' => 'Hijacked.'])->assertForbidden();
    $this->delete("/guest/c/two-guests-token/comments/{$first->public_id}")->assertForbidden();

    expect($first->refresh()->body)->toBe('First guest feedback.')
        ->and($first->deleted_at)->toBeNull();
});

test('a guest cannot edit member comments or team-only comments', function () {
    [$canvas, $member] = createGuestEditableCanvas('guest-member-token');
    $guestComment = identifyGuestAndComment($this, $canvas, 'guest-member-token', 'Client Reviewer', 'Guest feedback.');

    $memberComment = Comment::factory()->create([
        'workspace_id' => $canvas->workspace_id,
        'comment_thread_id' => $guestComment->comment_thread_id,
        'author_user_id' => $member->id,
        'body' => 'Member reply.',
        'visibility' => Comment::VISIBILITY_PUBLIC,
    ]);
    $teamComment = Comment::factory()->create([
        'workspace_id' => $canvas->workspace_id,
        'comment_thread_id' => $guestComment->comment_thread_id,
        'author_user_id' => $member->id,
        'body' => 'Team note.',
        'visibility' => Comment::VISIBILITY_TEAM,
    ]);

    $this->patch("/guest/c/guest-member-token/comments/{$memberComment->public_id}", ['body' => 'Changed.'])->assertForbidden();
    $this->patch("/guest/c/guest-member-token/comments/{$teamComment->public_id}", ['body' => 'Changed.'])->assertNotFound();
    $this->delete("/guest/c/guest-member-token/comments/{$teamComment->public_id}")->assertNotFound();

    expect($memberComment->refresh()->body)->toBe('Member reply.')
        ->and($teamComment->refresh()->body)->toBe('Team note.');
});

test('a guest link for one canvas cannot change comments on another canvas', function () {
    [$canvasA] = createGuestEditableCanvas('canvas-a-token');
    [$canvasB] = createGuestEditableCanvas('canvas-b-token');

    $commentOnB = identifyGuestAndComment($this, $canvasB, 'canvas-b-token', 'Client B', 'Feedback on canvas B.');
    identifyGuestAndComment($this, $canvasA, 'canvas-a-token', 'Client A', 'Feedback on canvas A.');

    $this->patch("/guest/c/canvas-a-token/comments/{$commentOnB->public_id}", ['body' => 'Cross-canvas edit.'])->assertNotFound();
    $this->delete("/guest/c/canvas-a-token/comments/{$commentOnB->public_id}")->assertNotFound();

    expect($commentOnB->refresh()->body)->toBe('Feedback on canvas B.');
});

test('guest edits are blocked once guest commenting is paused', function () {
    [$canvas] = createGuestEditableCanvas('paused-token');
    $comment = identifyGuestAndComment($this, $canvas, 'paused-token', 'Client Reviewer', 'Before pause.');

    $canvas->forceFill(['guest_commenting_enabled' => false])->save();

    $this->patch("/guest/c/paused-token/comments/{$comment->public_id}", ['body' => 'After pause.'])->assertForbidden();
    $this->get('/guest/c/paused-token')
        ->assertInertia(fn (Assert $page) => $page->where('canvas.review.threads.0.comments.0.canUpdate', false));

    expect($comment->refresh()->body)->toBe('Before pause.');
});

test('guest edits require a non-empty body', function () {
    [$canvas] = createGuestEditableCanvas('empty-body-token');
    $comment = identifyGuestAndComment($this, $canvas, 'empty-body-token', 'Client Reviewer', 'Keep me.');

    $this->patch("/guest/c/empty-body-token/comments/{$comment->public_id}", ['body' => ''])->assertSessionHasErrors('body');

    expect($comment->refresh()->body)->toBe('Keep me.');
    expect(CommentThread::query()->count())->toBe(1);
});
