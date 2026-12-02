<?php

use App\Domain\Activity\Actions\RecordActivity;
use App\Domain\Canvases\Actions\FinishCanvasReview;
use App\Domain\Canvases\Actions\InviteGuestToCanvas;
use App\Domain\Canvases\Enums\ReviewDecisionOutcome;
use App\Domain\Notifications\Actions\NotifyCanvasReviewDecisionOwner;
use App\Models\Activity;
use App\Models\Canvas;
use App\Models\CanvasReviewDecision;
use App\Models\GuestIdentity;
use App\Models\User;
use App\Notifications\CanvasReviewDecisionNotification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

test('finishing a review records an approved decision against the current version', function () {
    [, , $canvas, $owner] = createCommentableCanvas();
    $version = $canvas->versions()->sole();

    $this->actingAs($owner)
        ->post(route('canvases.review.finish', $canvas->public_id))
        ->assertRedirect();

    $decision = CanvasReviewDecision::query()->sole();

    expect($decision->workspace_id)->toBe($canvas->workspace_id)
        ->and($decision->canvas_id)->toBe($canvas->id)
        ->and($decision->canvas_version_id)->toBe($version->id)
        ->and($decision->actor_user_id)->toBe($owner->id)
        ->and($decision->guest_identity_id)->toBeNull()
        ->and($decision->outcome)->toBe(ReviewDecisionOutcome::Approved)
        ->and($decision->note)->toBeNull()
        ->and($version->refresh()->status)->toBe(Canvas::STATUS_REVIEW_FINISHED)
        ->and($version->review_finished_at)->not->toBeNull();
});

test('a member review decision creates safe activity and notifies a different canvas owner', function () {
    Notification::fake();
    [, , $canvas, $reviewer, $owner] = createCommentableCanvas('admin');
    $version = $canvas->versions()->sole();

    $this->actingAs($reviewer)
        ->post(route('canvases.review.finish', $canvas->public_id), [
            'decision' => ReviewDecisionOutcome::ChangesRequested->value,
            'note' => 'Sensitive decision note that must stay out of activity and notifications.',
        ])
        ->assertRedirect();

    $decision = CanvasReviewDecision::query()->sole();
    $activity = Activity::query()->where('event_type', 'review.changes_requested')->sole();

    expect($activity->actor_user_id)->toBe($reviewer->id)
        ->and($activity->guest_identity_id)->toBeNull()
        ->and($activity->event_type)->toBe('review.changes_requested')
        ->and($activity->properties)->toMatchArray([
            'canvas_public_id' => $canvas->public_id,
            'canvas_version_public_id' => $version->public_id,
            'decision_public_id' => $decision->public_id,
            'outcome' => ReviewDecisionOutcome::ChangesRequested->value,
        ])
        ->and(json_encode($activity->properties))->not->toContain('Sensitive decision note')
        ->not->toContain($reviewer->email);

    Notification::assertSentTo(
        $owner,
        CanvasReviewDecisionNotification::class,
        function (CanvasReviewDecisionNotification $notification) use ($owner, $canvas, $version, $decision, $reviewer): bool {
            $payload = $notification->toArray($owner);

            expect($payload)->toMatchArray([
                'canvas_public_id' => $canvas->public_id,
                'decision_public_id' => $decision->public_id,
                'actor_public_id' => $reviewer->public_id,
                'event_type' => 'review.changes_requested',
                'properties' => [
                    'canvas_version_public_id' => $version->public_id,
                    'outcome' => ReviewDecisionOutcome::ChangesRequested->value,
                ],
            ])
                ->and(json_encode($payload))->not->toContain('Sensitive decision note')
                ->not->toContain($reviewer->email);

            return true;
        },
    );
});

test('an owner is not notified about their own review decision', function () {
    Notification::fake();
    [, , $canvas, $owner] = createCommentableCanvas();

    $this->actingAs($owner)->post(route('canvases.review.finish', $canvas->public_id))->assertRedirect();

    Notification::assertNothingSent();
    expect(Activity::query()->sole()->actor_user_id)->toBe($owner->id);
});

test('canvas notification preference can suppress review decision notifications', function () {
    Notification::fake();
    [, , $canvas, $reviewer, $owner] = createCommentableCanvas('admin');
    $canvas->userNotifications()->create([
        'user_id' => $owner->id,
        'notification_preference' => 'replies',
    ]);

    $this->actingAs($reviewer)->post(route('canvases.review.finish', $canvas->public_id))->assertRedirect();

    Notification::assertNothingSent();
    expect(Activity::query()->count())->toBe(1);
});

test('a review decision persists an in-app owner notification with only safe data', function () {
    [, , $canvas, $reviewer, $owner] = createCommentableCanvas('admin');

    $this->actingAs($reviewer)
        ->post(route('canvases.review.finish', $canvas->public_id), [
            'note' => 'Private approval context.',
        ])
        ->assertRedirect();

    $notification = DatabaseNotification::query()
        ->where('notifiable_type', $owner->getMorphClass())
        ->where('notifiable_id', $owner->id)
        ->sole();

    expect(data_get($notification->data, 'canvas_public_id'))->toBe($canvas->public_id)
        ->and(data_get($notification->data, 'actor_public_id'))->toBe($reviewer->public_id)
        ->and(data_get($notification->data, 'event_type'))->toBe('review.approved')
        ->and(data_get($notification->data, 'properties.outcome'))->toBe(ReviewDecisionOutcome::Approved->value)
        ->and(json_encode($notification->data))->not->toContain('Private approval context.')
        ->not->toContain($reviewer->email);
});

test('a member can request changes with a bounded optional note', function () {
    [, , $canvas, $owner] = createCommentableCanvas();
    $version = $canvas->versions()->sole();

    $this->actingAs($owner)
        ->post(route('canvases.review.finish', $canvas->public_id), [
            'decision' => ReviewDecisionOutcome::ChangesRequested->value,
            'note' => 'Please address the remaining mobile navigation issue.',
            'canvas_version_id' => $version->public_id,
        ])
        ->assertRedirect();

    expect(CanvasReviewDecision::query()->sole())
        ->outcome->toBe(ReviewDecisionOutcome::ChangesRequested)
        ->note->toBe('Please address the remaining mobile navigation issue.');
});

test('review decisions reject invalid input duplicate completion and cross-canvas versions', function () {
    [, , $canvas, $owner] = createCommentableCanvas();
    [, , $otherCanvas] = createCommentableCanvas();

    $this->actingAs($owner)
        ->post(route('canvases.review.finish', $canvas->public_id), [
            'decision' => 'maybe',
            'note' => str_repeat('x', 2001),
        ])
        ->assertSessionHasErrors(['decision', 'note']);

    expect(CanvasReviewDecision::query()->count())->toBe(0);

    $this->actingAs($owner)
        ->post(route('canvases.review.finish', $canvas->public_id), [
            'canvas_version_id' => $otherCanvas->versions()->sole()->public_id,
        ])
        ->assertNotFound();

    $this->actingAs($owner)
        ->post(route('canvases.review.finish', $canvas->public_id))
        ->assertRedirect();

    $this->actingAs($owner)
        ->post(route('canvases.review.finish', $canvas->public_id))
        ->assertStatus(409);

    expect(CanvasReviewDecision::query()->count())->toBe(1);
});

test('reopening retains append-only decision history and permits a later decision', function () {
    [, , $canvas, $owner] = createCommentableCanvas();

    $this->actingAs($owner)->post(route('canvases.review.finish', $canvas->public_id));
    $this->actingAs($owner)->post(route('canvases.review.reopen', $canvas->public_id))->assertRedirect();

    expect(CanvasReviewDecision::query()->count())->toBe(1)
        ->and($canvas->versions()->sole()->status)->toBe(Canvas::STATUS_ACTIVE)
        ->and($canvas->versions()->sole()->review_finished_at)->toBeNull();

    $this->actingAs($owner)->post(route('canvases.review.finish', $canvas->public_id), [
        'decision' => ReviewDecisionOutcome::ChangesRequested->value,
        'note' => 'One more revision is needed.',
    ]);

    expect(CanvasReviewDecision::query()->count())->toBe(2);
});

test('review history is serialized only for the selected canvas version', function () {
    [, , $canvas, $owner] = createCommentableCanvas();
    $firstVersion = $canvas->versions()->sole();

    $this->actingAs($owner)->post(route('canvases.review.finish', $canvas->public_id), [
        'note' => 'Version one approved.',
        'canvas_version_id' => $firstVersion->public_id,
    ]);
    $this->actingAs($owner)->post(route('canvases.review.reopen', $canvas->public_id));

    $secondVersion = $canvas->versions()->create([
        'workspace_id' => $canvas->workspace_id,
        'project_id' => $canvas->project_id,
        'version_number' => 2,
        'created_by_user_id' => $owner->id,
        'status' => Canvas::STATUS_ACTIVE,
    ]);
    $this->actingAs($owner)->post(route('canvases.review.finish', $canvas->public_id), [
        'decision' => ReviewDecisionOutcome::ChangesRequested->value,
        'note' => 'Version two needs changes.',
        'canvas_version_id' => $secondVersion->public_id,
    ]);

    $this->actingAs($owner)
        ->get(route('canvases.review', $canvas->public_id))
        ->assertInertia(fn ($page) => $page
            ->has('canvas.review.decisions', 1)
            ->where('canvas.review.decisions.0.note', 'Version two needs changes.'));

    $this->actingAs($owner)
        ->get(route('canvases.review', ['canvas' => $canvas->public_id, 'version' => 1]))
        ->assertInertia(fn ($page) => $page
            ->has('canvas.review.decisions', 1)
            ->where('canvas.review.decisions.0.note', 'Version one approved.'));
});

test('an invited guest decision is bound to its identity and serialized without email', function () {
    Notification::fake();
    [, , $canvas, , $owner] = createCommentableCanvas();
    $canvas->forceFill(['guest_access_mode' => Canvas::GUEST_ACCESS_INVITED])->save();
    Mail::fake();
    $invitation = app(InviteGuestToCanvas::class)->handle($canvas, $owner, 'private-client@example.test', null, now()->addWeek());

    $this->post('/guest/c/'.$invitation['token'].'/identify', ['name' => 'Client Reviewer'])->assertRedirect();
    $cookieName = 'canvascue_guest_'.$canvas->public_id;
    $this->withCookie($cookieName, Cookie::queued($cookieName)->getValue());

    $this->post('/guest/c/'.$invitation['token'].'/finish-review', [
        'decision' => ReviewDecisionOutcome::ChangesRequested->value,
        'note' => 'Please revise the landing-page copy.',
        'canvas_version_id' => $canvas->versions()->sole()->public_id,
    ])->assertRedirect();

    $decision = CanvasReviewDecision::query()->sole();
    $activity = Activity::query()->where('event_type', 'review.changes_requested')->sole();
    expect($decision->actor_user_id)->toBeNull()
        ->and($decision->guest_identity_id)->not->toBeNull()
        ->and($decision->outcome)->toBe(ReviewDecisionOutcome::ChangesRequested)
        ->and($activity->actor_user_id)->toBeNull()
        ->and($activity->guest_identity_id)->toBe($decision->guest_identity_id)
        ->and($activity->event_type)->toBe('review.changes_requested')
        ->and(json_encode($activity->properties))->not->toContain('Please revise the landing-page copy.')
        ->not->toContain('private-client@example.test');

    Notification::assertSentTo($owner, CanvasReviewDecisionNotification::class, function ($notification) use ($owner): bool {
        $payload = $notification->toArray($owner);

        expect($payload['actor_name'])->toBe('Client Reviewer')
            ->and(json_encode($payload))->not->toContain('private-client@example.test')
            ->not->toContain('Please revise the landing-page copy.');

        return true;
    });

    $this->get('/guest/c/'.$invitation['token'])
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('canvas.review.decisions.0.id', $decision->public_id)
            ->where('canvas.review.decisions.0.outcome', ReviewDecisionOutcome::ChangesRequested->value)
            ->where('canvas.review.decisions.0.note', 'Please revise the landing-page copy.')
            ->where('canvas.review.decisions.0.actorName', 'Client Reviewer')
            ->missing('canvas.review.decisions.0.actorEmail'));

    expect($this->get('/guest/c/'.$invitation['token'])->getContent())
        ->not->toContain('private-client@example.test');
});

test('an outsider cannot record a decision in another workspace', function () {
    Notification::fake();
    [, , $canvas] = createCommentableCanvas();
    $outsider = createOutsider();

    $this->actingAs($outsider)
        ->post(route('canvases.review.finish', $canvas->public_id), [
            'decision' => 'invalid-even-before-validation',
            'note' => str_repeat('x', 2001),
        ])
        ->assertForbidden();

    expect(CanvasReviewDecision::query()->count())->toBe(0)
        ->and(Activity::query()->count())->toBe(0);
    Notification::assertNothingSent();
});

test('notification delivery failure cannot undo a committed review decision', function () {
    [, , $canvas, $reviewer] = createCommentableCanvas('admin');
    app()->instance(NotifyCanvasReviewDecisionOwner::class, new class extends NotifyCanvasReviewDecisionOwner
    {
        public function handle(CanvasReviewDecision $decision, User|GuestIdentity $actor): void
        {
            throw new RuntimeException('Notification transport unavailable.');
        }
    });

    $this->actingAs($reviewer)->post(route('canvases.review.finish', $canvas->public_id))->assertRedirect();

    expect(CanvasReviewDecision::query()->count())->toBe(1)
        ->and(Activity::query()->count())->toBe(1)
        ->and($canvas->refresh()->status)->toBe(Canvas::STATUS_REVIEW_FINISHED);
});

test('activity persistence failure rolls back the decision and review completion atomically', function () {
    [, , $canvas, $owner] = createCommentableCanvas();
    app()->instance(RecordActivity::class, new class extends RecordActivity
    {
        public function handle(int $workspaceId, User|GuestIdentity|null $actor, Model $subject, string $eventType, array $properties = []): Activity
        {
            throw new RuntimeException('Activity storage unavailable.');
        }
    });

    expect(fn () => app(FinishCanvasReview::class)->handle($canvas, $owner))
        ->toThrow(RuntimeException::class, 'Activity storage unavailable.');

    expect(CanvasReviewDecision::query()->count())->toBe(0)
        ->and(Activity::query()->count())->toBe(0)
        ->and($canvas->refresh()->status)->toBe(Canvas::STATUS_ACTIVE)
        ->and($canvas->versions()->sole()->status)->toBe(Canvas::STATUS_ACTIVE);
});
