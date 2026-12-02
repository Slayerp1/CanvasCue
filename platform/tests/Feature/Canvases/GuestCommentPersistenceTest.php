<?php

use App\Domain\Activity\Actions\RecordActivity;
use App\Domain\Notifications\Actions\NotifyCommentThreadParticipants;
use App\Models\Activity;
use App\Models\Canvas;
use App\Models\CanvasShareLink;
use App\Models\Comment;
use App\Models\CommentThread;
use App\Models\GuestIdentity;
use App\Models\User;
use App\Notifications\CommentThreadActivityNotification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;

function createGuestCommentCanvas(string $token): array
{
    [, , $canvas, , $owner] = createCommentableCanvas();
    $canvas->forceFill([
        'guest_access_mode' => Canvas::GUEST_ACCESS_LINK,
        'guest_commenting_enabled' => true,
    ])->save();

    CanvasShareLink::query()->create([
        'canvas_id' => $canvas->id,
        'token_hash' => hash('sha256', $token),
        'created_by_user_id' => $owner->id,
    ]);

    return [$canvas, $owner];
}

function guestAnchor(): array
{
    return [
        'normalized' => ['x' => 0.4, 'y' => 0.6],
        'viewport' => ['width' => 1440, 'height' => 900],
        'route' => ['path' => '/guest-review', 'title' => 'Guest review'],
        'scroll' => ['x' => 0, 'y' => 120],
    ];
}

test('identifying a guest persists only a hash of a canvas-scoped browser token', function () {
    [$canvas] = createGuestCommentCanvas('identify-token');

    $this->post('/guest/c/identify-token/identify', [
        'name' => 'Client Reviewer',
        'email' => 'client@example.test',
    ])->assertRedirect();

    $identity = GuestIdentity::query()->sole();
    $cookieName = 'canvascue_guest_'.$canvas->public_id;
    $rawToken = Cookie::queued($cookieName)?->getValue();

    expect($identity->canvas_id)->toBe($canvas->id)
        ->and($identity->display_name)->toBe('Client Reviewer')
        ->and($identity->email)->toBe('client@example.test')
        ->and($rawToken)->toBeString()->not->toBe('')
        ->and($identity->browser_token_hash)->toBe(hash('sha256', $rawToken))
        ->and($identity->browser_token_hash)->not->toBe($rawToken)
        ->and(session()->has('guest_identity_token_'.$canvas->public_id))->toBeFalse();
});

test('identified guests can create public threads and replies on their shared canvas', function () {
    [$canvas, $owner] = createGuestCommentCanvas('comment-token');

    $this->post('/guest/c/comment-token/identify', [
        'name' => 'Client Reviewer',
        'email' => 'private-client@example.test',
    ])->assertRedirect();
    $cookieName = 'canvascue_guest_'.$canvas->public_id;
    $this->withCookie($cookieName, Cookie::queued($cookieName)->getValue());

    $this->post('/guest/c/comment-token/threads', [
        'body' => 'Guest-created feedback.',
        'title' => 'Guest feedback',
        'canvas_version_id' => $canvas->versions()->firstOrFail()->public_id,
        'anchor' => guestAnchor(),
    ])->assertRedirect();

    $thread = CommentThread::query()->with('comments')->sole();
    $identity = GuestIdentity::query()->sole();

    expect($thread->created_by_user_id)->toBeNull()
        ->and($thread->guest_identity_id)->toBe($identity->id)
        ->and($thread->visibility)->toBe(CommentThread::VISIBILITY_PUBLIC)
        ->and($thread->comments->first()->guest_identity_id)->toBe($identity->id)
        ->and($thread->comments->first()->visibility)->toBe(Comment::VISIBILITY_PUBLIC);

    $this->post('/guest/c/comment-token/threads/'.$thread->public_id.'/comments', [
        'body' => 'Guest follow-up reply.',
    ])->assertRedirect();

    expect($thread->comments()->count())->toBe(2)
        ->and($thread->comments()->latest('id')->firstOrFail()->guest_identity_id)->toBe($identity->id);

    $activities = Activity::query()->orderBy('id')->get();
    expect($activities)->toHaveCount(2)
        ->and($activities[0]->event_type)->toBe('comment_thread.created')
        ->and($activities[1]->event_type)->toBe('comment.created')
        ->and($activities[0]->guest_identity_id)->toBe($identity->id)
        ->and($activities[1]->guest_identity_id)->toBe($identity->id)
        ->and(json_encode($activities->pluck('properties')))->not->toContain('Guest-created feedback.')
        ->not->toContain('Guest follow-up reply.');

    // Both notifications can share a created_at second (MySQL), so assert without relying on order.
    $notifications = $owner->notifications()->get();
    expect($notifications)->toHaveCount(2)
        ->and($notifications->pluck('type')->unique()->all())->toBe([CommentThreadActivityNotification::class])
        ->and($notifications->pluck('data.event_type')->sort()->values()->all())->toBe(['comment.created', 'comment_thread.created'])
        ->and($notifications->pluck('data.actor_name')->unique()->all())->toBe(['Client Reviewer'])
        ->and(json_encode($notifications->pluck('data')))->not->toContain('Guest-created feedback.')
        ->not->toContain('Guest follow-up reply.')
        ->not->toContain('private-client@example.test');

    $this->get('/guest/c/comment-token')->assertInertia(fn (Assert $page) => $page
        ->where('canvas.review.threads.0.creator.name', 'Client Reviewer')
        ->where('canvas.review.threads.0.comments.0.authorName', 'Client Reviewer')
        ->where('canvas.review.threads.0.comments.1.authorName', 'Client Reviewer'));
});

test('replies-only preference suppresses a guest thread notification but permits its reply notification', function () {
    [$canvas, $owner] = createGuestCommentCanvas('preference-token');
    $canvas->userNotifications()->create([
        'user_id' => $owner->id,
        'notification_preference' => 'replies',
    ]);
    $this->post('/guest/c/preference-token/identify', ['name' => 'Client Reviewer'])->assertRedirect();
    $cookieName = 'canvascue_guest_'.$canvas->public_id;
    $this->withCookie($cookieName, Cookie::queued($cookieName)->getValue());

    $this->post('/guest/c/preference-token/threads', [
        'body' => 'Initial guest feedback.',
        'canvas_version_id' => $canvas->versions()->firstOrFail()->public_id,
        'anchor' => guestAnchor(),
    ])->assertRedirect();
    $thread = $canvas->commentThreads()->sole();
    expect($owner->notifications()->count())->toBe(0);

    $this->post('/guest/c/preference-token/threads/'.$thread->public_id.'/comments', [
        'body' => 'Guest reply.',
    ])->assertRedirect();

    expect($owner->notifications()->count())->toBe(1)
        ->and($owner->notifications()->sole()->data['event_type'])->toBe('comment.created');
});

test('notification failure cannot undo a guest thread or its audit activity', function () {
    [$canvas] = createGuestCommentCanvas('notification-failure-token');
    $this->post('/guest/c/notification-failure-token/identify', ['name' => 'Client Reviewer'])->assertRedirect();
    $cookieName = 'canvascue_guest_'.$canvas->public_id;
    $this->withCookie($cookieName, Cookie::queued($cookieName)->getValue());
    app()->instance(NotifyCommentThreadParticipants::class, new class extends NotifyCommentThreadParticipants
    {
        public function handle(CommentThread $thread, User|GuestIdentity $actor, string $eventType, array $properties = [], iterable $additionalRecipients = []): void
        {
            throw new RuntimeException('Notification transport unavailable.');
        }
    });

    $this->post('/guest/c/notification-failure-token/threads', [
        'body' => 'Persist despite notification failure.',
        'canvas_version_id' => $canvas->versions()->firstOrFail()->public_id,
        'anchor' => guestAnchor(),
    ])->assertRedirect();

    expect($canvas->commentThreads()->count())->toBe(1)
        ->and(Activity::query()->where('event_type', 'comment_thread.created')->count())->toBe(1);
});

test('guest thread activity failure atomically rolls back the thread and initial comment', function () {
    [$canvas] = createGuestCommentCanvas('activity-failure-token');
    $this->post('/guest/c/activity-failure-token/identify', ['name' => 'Client Reviewer'])->assertRedirect();
    $cookieName = 'canvascue_guest_'.$canvas->public_id;
    $this->withCookie($cookieName, Cookie::queued($cookieName)->getValue());
    app()->instance(RecordActivity::class, new class extends RecordActivity
    {
        public function handle(int $workspaceId, User|GuestIdentity|null $actor, Model $subject, string $eventType, array $properties = []): Activity
        {
            throw new RuntimeException('Activity storage unavailable.');
        }
    });

    $this->post('/guest/c/activity-failure-token/threads', [
        'body' => 'Must roll back.',
        'canvas_version_id' => $canvas->versions()->firstOrFail()->public_id,
        'anchor' => guestAnchor(),
    ])->assertServerError();

    expect($canvas->commentThreads()->count())->toBe(0)
        ->and(Comment::query()->count())->toBe(0)
        ->and(Activity::query()->count())->toBe(0);
});

test('a removed canvas owner does not receive guest activity notifications', function () {
    [$canvas, $owner] = createGuestCommentCanvas('removed-owner-token');
    $canvas->workspace->members()->where('user_id', $owner->id)->delete();
    $this->post('/guest/c/removed-owner-token/identify', ['name' => 'Client Reviewer'])->assertRedirect();
    $cookieName = 'canvascue_guest_'.$canvas->public_id;
    $this->withCookie($cookieName, Cookie::queued($cookieName)->getValue());

    $this->post('/guest/c/removed-owner-token/threads', [
        'body' => 'Persist without notifying a removed user.',
        'canvas_version_id' => $canvas->versions()->firstOrFail()->public_id,
        'anchor' => guestAnchor(),
    ])->assertRedirect();

    expect(Activity::query()->where('event_type', 'comment_thread.created')->count())->toBe(1)
        ->and($owner->notifications()->count())->toBe(0);
});

test('guest identity and thread access cannot cross canvas boundaries', function () {
    [$firstCanvas, $firstOwner] = createGuestCommentCanvas('first-token');
    [$secondCanvas, $secondOwner] = createGuestCommentCanvas('second-token');

    $this->post('/guest/c/first-token/identify', ['name' => 'First Client'])->assertRedirect();
    $firstCookieName = 'canvascue_guest_'.$firstCanvas->public_id;
    $firstRawToken = Cookie::queued($firstCookieName)->getValue();
    $this->post('/guest/c/second-token/identify', ['name' => 'Second Client'])->assertRedirect();
    $secondCookieName = 'canvascue_guest_'.$secondCanvas->public_id;
    $secondRawToken = Cookie::queued($secondCookieName)->getValue();
    $this->withCookie($firstCookieName, $firstRawToken)
        ->withCookie($secondCookieName, $secondRawToken);
    $this->post('/guest/c/first-token/threads', [
        'body' => 'First canvas feedback.',
        'canvas_version_id' => $firstCanvas->versions()->firstOrFail()->public_id,
        'anchor' => guestAnchor(),
    ])->assertRedirect();

    $thread = CommentThread::query()->where('canvas_id', $firstCanvas->id)->sole();

    $this->post('/guest/c/second-token/threads/'.$thread->public_id.'/comments', [
        'body' => 'Cross-canvas attempt.',
    ])->assertNotFound();

    expect($secondCanvas->commentThreads()->count())->toBe(0)
        ->and($thread->comments()->count())->toBe(1)
        ->and($firstOwner->notifications()->count())->toBe(1)
        ->and($secondOwner->notifications()->count())->toBe(0)
        ->and(Activity::query()->where('workspace_id', $secondCanvas->workspace_id)->count())->toBe(0);
});

test('paused expired and finished canvases reject guest comments without blocking members', function (array $canvasState) {
    [$canvas, $owner] = createGuestCommentCanvas('blocked-token');
    $canvas->forceFill($canvasState)->save();
    $this->post('/guest/c/blocked-token/identify', ['name' => 'Client Reviewer'])->assertRedirect();

    $this->post('/guest/c/blocked-token/threads', [
        'body' => 'Should be rejected.',
        'canvas_version_id' => $canvas->versions()->firstOrFail()->public_id,
        'anchor' => guestAnchor(),
    ])->assertForbidden();

    $this->actingAs($owner)->post(route('canvases.review.comment-threads.store', $canvas->public_id), [
        'body' => 'Authorized member comment.',
        'canvas_version_id' => $canvas->versions()->firstOrFail()->public_id,
        'anchor' => guestAnchor(),
    ])->assertRedirect();

    expect($canvas->commentThreads()->count())->toBe(1);
})->with([
    'paused' => [['guest_commenting_enabled' => false]],
    'deadline elapsed' => [['feedback_deadline_at' => now()->subDay()]],
    'review finished' => [[
        'status' => Canvas::STATUS_REVIEW_FINISHED,
        'review_finished_at' => now(),
    ]],
]);

test('guest writes revalidate password and share-link revocation on every request', function () {
    [$canvas] = createGuestCommentCanvas('guarded-token');
    $canvas->forceFill(['password_hash' => Hash::make('review-secret')])->save();

    $this->post('/guest/c/guarded-token/identify', ['name' => 'Client Reviewer'])->assertForbidden();
    $this->post('/guest/c/guarded-token/unlock', ['password' => 'review-secret'])->assertRedirect();
    $this->post('/guest/c/guarded-token/identify', ['name' => 'Client Reviewer'])->assertRedirect();

    $cookieName = 'canvascue_guest_'.$canvas->public_id;
    $this->withCookie($cookieName, Cookie::queued($cookieName)->getValue());
    CanvasShareLink::query()->sole()->forceFill(['revoked_at' => now()])->save();

    $this->post('/guest/c/guarded-token/threads', [
        'body' => 'Revoked attempt.',
        'canvas_version_id' => $canvas->versions()->firstOrFail()->public_id,
        'anchor' => guestAnchor(),
    ])->assertNotFound();

    expect($canvas->commentThreads()->count())->toBe(0);
});

test('the guest review page reports the same comment rule the endpoints enforce', function (array $canvasState, bool $canComment, ?string $reason) {
    [$canvas] = createGuestCommentCanvas('rule-token');
    $canvas->forceFill($canvasState)->save();

    $this->get('/guest/c/rule-token')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('canvas.review.guest.canComment', $canComment)
            ->where('canvas.review.guest.commentBlockReason', $reason)
            ->where('canvas.review.guest.viewOnly', false));
})->with([
    'open' => [[], true, null],
    'paused' => [['guest_commenting_enabled' => false], false, 'paused'],
    'deadline elapsed' => [['feedback_deadline_at' => now()->subDay()], false, 'deadline'],
    'review finished' => [['status' => Canvas::STATUS_REVIEW_FINISHED, 'review_finished_at' => now()], false, 'closed'],
    'archived' => [['archived_at' => now()], false, 'closed'],
]);
