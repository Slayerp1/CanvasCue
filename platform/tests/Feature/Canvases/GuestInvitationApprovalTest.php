<?php

use App\Domain\Canvases\Actions\InviteGuestToCanvas;
use App\Domain\Canvases\Actions\RevokeCanvasInvitation;
use App\Domain\Canvases\Services\GuestReviewAccess;
use App\Events\ReviewFinished;
use App\Mail\CanvasInvitationMail;
use App\Models\Activity;
use App\Models\Canvas;
use App\Models\GuestIdentity;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;

test('canvas invitations queue a tokenized email without storing the raw token', function () {
    [, , $canvas, , $owner] = createCommentableCanvas();
    $canvas->forceFill(['guest_access_mode' => Canvas::GUEST_ACCESS_INVITED])->save();
    Mail::fake();

    $result = app(InviteGuestToCanvas::class)->handle(
        $canvas,
        $owner,
        'client@example.test',
        'Please review this release.',
        now()->addWeek(),
    );

    expect($result['invitation']->token_hash)->toBe(hash('sha256', $result['token']))
        ->and($result['invitation']->token_hash)->not->toBe($result['token']);

    $activity = Activity::query()->where('event_type', 'canvas.invitation_sent')->sole();
    expect($activity->properties)->toMatchArray([
        'canvas_public_id' => $canvas->public_id,
        'invitation_public_id' => $result['invitation']->public_id,
    ])->and(json_encode($activity->properties))
        ->not->toContain('client@example.test')
        ->not->toContain('Please review this release.')
        ->not->toContain($result['token']);

    Mail::assertQueued(CanvasInvitationMail::class, function (CanvasInvitationMail $mail): bool {
        return $mail->hasTo('client@example.test')
            && str_contains($mail->acceptUrl, '/guest/c/')
            && ! str_contains($mail->acceptUrl, $mail->invitation->token_hash);
    });
});

test('opening an invited review records acceptance and binds its email to the guest identity', function () {
    [, , $canvas, , $owner] = createCommentableCanvas();
    $canvas->forceFill(['guest_access_mode' => Canvas::GUEST_ACCESS_INVITED])->save();
    Mail::fake();
    $result = app(InviteGuestToCanvas::class)->handle($canvas, $owner, 'client@example.test', null, now()->addWeek());

    $this->get('/guest/c/'.$result['token'])->assertOk();
    app(GuestReviewAccess::class)->acceptInvitation($result['token']);

    expect($result['invitation']->refresh()->accepted_at)->not->toBeNull()
        ->and(GuestIdentity::query()->sole()->email)->toBe('client@example.test')
        ->and(Activity::query()->where('event_type', 'canvas.invitation_accepted')->count())->toBe(1);
});

test('revoking a canvas invitation records one privacy-safe activity', function () {
    [, , $canvas, , $owner] = createCommentableCanvas();
    Mail::fake();
    $result = app(InviteGuestToCanvas::class)->handle(
        $canvas,
        $owner,
        'private-client@example.test',
        'Confidential invitation message.',
        now()->addWeek(),
    );

    $action = app(RevokeCanvasInvitation::class);
    $action->handle($result['invitation'], $owner);
    $action->handle($result['invitation']->refresh(), $owner);

    $activity = Activity::query()->where('event_type', 'canvas.invitation_revoked')->sole();
    expect($result['invitation']->refresh()->revoked_at)->not->toBeNull()
        ->and(json_encode($activity->properties))
        ->not->toContain('private-client@example.test')
        ->not->toContain('Confidential invitation message.')
        ->not->toContain($result['token']);
});

test('an identified invited guest can finish an active review but cannot reopen it', function () {
    [, , $canvas, , $owner] = createCommentableCanvas();
    $canvas->forceFill(['guest_access_mode' => Canvas::GUEST_ACCESS_INVITED])->save();
    Mail::fake();
    Event::fake([ReviewFinished::class]);
    $result = app(InviteGuestToCanvas::class)->handle($canvas, $owner, 'client@example.test', null, now()->addWeek());

    $this->post('/guest/c/'.$result['token'].'/identify', ['name' => 'Client Reviewer'])->assertRedirect();
    $cookieName = 'canvascue_guest_'.$canvas->public_id;
    $this->withCookie($cookieName, Cookie::queued($cookieName)->getValue());

    $this->post('/guest/c/'.$result['token'].'/finish-review')->assertRedirect();

    expect($canvas->refresh()->status)->toBe(Canvas::STATUS_REVIEW_FINISHED)
        ->and($canvas->review_finished_at)->not->toBeNull();
    Event::assertDispatched(ReviewFinished::class);

    $this->post('/guest/c/'.$result['token'].'/finish-review')->assertForbidden();
    $this->post(route('canvases.review.reopen', $canvas->public_id))->assertRedirect(route('login'));
});
