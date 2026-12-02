<?php

use App\Domain\Activity\Actions\RecordActivity;
use App\Domain\Canvases\Actions\ReopenCanvasReview;
use App\Models\Activity;
use App\Models\Canvas;
use App\Models\GuestIdentity;
use App\Models\User;
use App\Notifications\CanvasReviewReopenedNotification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Notification;

test('authorized canvas manager can finish and reopen a review', function () {
    [, , $canvas, $owner] = createCommentableCanvas();

    $this
        ->actingAs($owner)
        ->post(route('canvases.review.finish', $canvas->public_id))
        ->assertRedirect()
        ->assertSessionHas('status', 'canvas-review-finished');

    expect($canvas->refresh()->status)->toBe(Canvas::STATUS_REVIEW_FINISHED)
        ->and($canvas->review_finished_at)->not->toBeNull();

    $this
        ->actingAs($owner)
        ->post(route('canvases.review.reopen', $canvas->public_id))
        ->assertRedirect()
        ->assertSessionHas('status', 'canvas-review-reopened');

    expect($canvas->refresh()->status)->toBe(Canvas::STATUS_ACTIVE)
        ->and($canvas->review_finished_at)->toBeNull()
        ->and(Activity::query()->where('event_type', 'review.reopened')->count())->toBe(1);
});

test('a different authorized manager reopening a review safely notifies the canvas owner', function () {
    Notification::fake();
    [, , $canvas, $manager, $owner] = createCommentableCanvas('admin');

    $this->actingAs($owner)->post(route('canvases.review.finish', $canvas->public_id))->assertRedirect();
    $this->actingAs($manager)->post(route('canvases.review.reopen', $canvas->public_id))->assertRedirect();

    $activity = Activity::query()->where('event_type', 'review.reopened')->sole();
    expect($activity->actor_user_id)->toBe($manager->id)
        ->and($activity->properties)->toMatchArray([
            'canvas_public_id' => $canvas->public_id,
            'canvas_version_public_id' => $canvas->versions()->sole()->public_id,
        ]);

    Notification::assertSentTo($owner, CanvasReviewReopenedNotification::class, function ($notification) use ($owner, $manager, $canvas): bool {
        $payload = $notification->toArray($owner);

        expect($payload)->toMatchArray([
            'canvas_public_id' => $canvas->public_id,
            'actor_public_id' => $manager->public_id,
            'event_type' => 'review.reopened',
        ])
            ->and(json_encode($payload))->not->toContain($manager->email);

        return true;
    });
});

test('reopen rejects duplicate state changes without appending duplicate activity', function () {
    [, , $canvas, $owner] = createCommentableCanvas();

    $this->actingAs($owner)->post(route('canvases.review.finish', $canvas->public_id));
    $this->actingAs($owner)->post(route('canvases.review.reopen', $canvas->public_id))->assertRedirect();
    $this->actingAs($owner)->post(route('canvases.review.reopen', $canvas->public_id))->assertStatus(409);

    expect(Activity::query()->where('event_type', 'review.reopened')->count())->toBe(1);
});

test('reopen activity failure atomically preserves the finished review state', function () {
    [, , $canvas, $owner] = createCommentableCanvas();
    $this->actingAs($owner)->post(route('canvases.review.finish', $canvas->public_id));

    app()->instance(RecordActivity::class, new class extends RecordActivity
    {
        public function handle(int $workspaceId, User|GuestIdentity|null $actor, Model $subject, string $eventType, array $properties = []): Activity
        {
            throw new RuntimeException('Activity storage unavailable.');
        }
    });

    expect(fn () => app(ReopenCanvasReview::class)->handle($canvas->refresh(), $owner))
        ->toThrow(RuntimeException::class, 'Activity storage unavailable.');

    expect($canvas->refresh()->status)->toBe(Canvas::STATUS_REVIEW_FINISHED)
        ->and($canvas->versions()->sole()->status)->toBe(Canvas::STATUS_REVIEW_FINISHED)
        ->and(Activity::query()->where('event_type', 'review.reopened')->count())->toBe(0);
});

test('outsider cannot finish or reopen another workspace review', function () {
    [, , $canvas] = createCommentableCanvas();
    $outsider = createOutsider();

    $this
        ->actingAs($outsider)
        ->post(route('canvases.review.finish', $canvas->public_id))
        ->assertForbidden();

    $canvas->forceFill([
        'status' => Canvas::STATUS_REVIEW_FINISHED,
        'review_finished_at' => now(),
    ])->save();

    $this
        ->actingAs($outsider)
        ->post(route('canvases.review.reopen', $canvas->public_id))
        ->assertForbidden();
});
