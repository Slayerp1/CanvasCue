<?php

use App\Console\Commands\SendDailyDigests;
use App\Domain\Notifications\Enums\EmailDeliveryMode;
use App\Domain\Notifications\Services\ResolveEmailDeliveryPreference;
use App\Jobs\SendCanvasReminderJob;
use App\Jobs\SendUserNotificationDigestJob;
use App\Mail\CanvasFeedbackReminderMail;
use App\Mail\DigestMailable;
use App\Models\CanvasReminder;
use App\Models\User;
use App\Models\WorkspaceMember;
use App\Notifications\CanvasDeadlineReminderNotification;
use App\Notifications\CanvasReviewDecisionNotification;
use App\Notifications\CommentThreadActivityNotification;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

test('email preferences normalize existing settings to immediate digest and muted modes', function () {
    $resolver = app(ResolveEmailDeliveryPreference::class);
    $user = User::factory()->create();

    expect($resolver->mode($user))->toBe(EmailDeliveryMode::Digest);

    $user->forceFill(['notification_preferences' => [
        'email_notifications_enabled' => true,
        'email_notification_frequency' => 'instantly',
    ]])->save();
    expect($resolver->mode($user->refresh()))->toBe(EmailDeliveryMode::Immediate);

    $user->forceFill(['notification_preferences' => [
        'email_notifications_enabled' => false,
        'email_notification_frequency' => 'instantly',
    ]])->save();
    expect($resolver->mode($user->refresh()))->toBe(EmailDeliveryMode::Muted);

    $user->forceFill([
        'notification_preferences' => [
            'email_notifications_enabled' => true,
            'email_notification_frequency' => 'once_per_day',
        ],
        'notification_digest_sent_at' => now(),
    ])->save();
    expect($resolver->digestIsDue($user->refresh(), now()))->toBeFalse()
        ->and($resolver->digestIsDue($user, now()->addDay()))->toBeTrue();

    $user->forceFill(['notification_preferences' => [
        'email_notifications_enabled' => true,
        'email_notification_frequency' => 'unsupported-value',
    ]])->save();
    expect($resolver->mode($user->refresh()))->toBe(EmailDeliveryMode::Muted);
});

test('digest command dispatches only due digest users', function () {
    Queue::fake();
    $due = User::factory()->create(['notification_preferences' => [
        'email_notifications_enabled' => true,
        'email_notification_frequency' => 'every_30_minutes',
    ]]);
    $notDue = User::factory()->create([
        'notification_preferences' => [
            'email_notifications_enabled' => true,
            'email_notification_frequency' => 'every_30_minutes',
        ],
        'notification_digest_sent_at' => now()->subMinutes(10),
    ]);
    $immediate = User::factory()->create(['notification_preferences' => [
        'email_notifications_enabled' => true,
        'email_notification_frequency' => 'instantly',
    ]]);
    $muted = User::factory()->create(['notification_preferences' => [
        'email_notifications_enabled' => false,
        'email_notification_frequency' => 'once_per_day',
    ]]);

    $this->artisan(SendDailyDigests::class)->assertSuccessful();

    Queue::assertPushed(SendUserNotificationDigestJob::class, fn ($job): bool => $job->userId === $due->id);
    Queue::assertNotPushed(SendUserNotificationDigestJob::class, fn ($job): bool => in_array($job->userId, [
        $notDue->id,
        $immediate->id,
        $muted->id,
    ], true));
});

test('digest job emails only safe currently authorized notification labels and checkpoints delivery', function () {
    Mail::fake();
    [, , $canvas, $owner] = createCommentableCanvas();
    [, , $otherCanvas] = createCommentableCanvas();
    $owner->forceFill(['notification_preferences' => [
        'email_notifications_enabled' => true,
        'email_notification_frequency' => 'once_per_day',
    ]])->save();

    DatabaseNotification::query()->create([
        'id' => '51111111-1111-4111-8111-111111111111',
        'type' => CommentThreadActivityNotification::class,
        'notifiable_type' => $owner->getMorphClass(),
        'notifiable_id' => $owner->id,
        'data' => [
            'workspace_public_id' => $canvas->workspace->public_id,
            'canvas_public_id' => $canvas->public_id,
            'actor_name' => 'Client Reviewer',
            'label' => 'New reply on a comment thread',
            'body' => 'Never include this body.',
            'email' => 'private-client@example.test',
        ],
        'created_at' => now()->subMinute(),
        'updated_at' => now()->subMinute(),
    ]);
    DatabaseNotification::query()->create([
        'id' => '52222222-2222-4222-8222-222222222222',
        'type' => CommentThreadActivityNotification::class,
        'notifiable_type' => $owner->getMorphClass(),
        'notifiable_id' => $owner->id,
        'data' => [
            'workspace_public_id' => $otherCanvas->workspace->public_id,
            'canvas_public_id' => $otherCanvas->public_id,
            'actor_name' => 'Other Tenant',
            'label' => 'Must be filtered',
        ],
        'created_at' => now()->subMinute(),
        'updated_at' => now()->subMinute(),
    ]);

    app()->call([new SendUserNotificationDigestJob($owner->id), 'handle']);

    Mail::assertSent(DigestMailable::class, function (DigestMailable $mail) use ($owner): bool {
        expect($mail->hasTo($owner->email))->toBeTrue()
            ->and($mail->digests)->toBe(['Client Reviewer — New reply on a comment thread'])
            ->and(json_encode($mail->digests))->not->toContain('Never include this body')
            ->not->toContain('private-client@example.test')
            ->not->toContain('Other Tenant');

        return true;
    });
    expect($owner->refresh()->notification_digest_sent_at)->not->toBeNull();

    app()->call([new SendUserNotificationDigestJob($owner->id), 'handle']);
    Mail::assertSentCount(1);
});

test('registered deadline recipients follow immediate and muted email preferences', function () {
    Notification::fake();
    [, , $canvas, $recipient, $owner] = createCommentableCanvas(WorkspaceMember::ROLE_MEMBER);
    $canvas->forceFill(['feedback_deadline_at' => now()->addDay()])->save();
    $recipient->forceFill(['notification_preferences' => [
        'email_notifications_enabled' => true,
        'email_notification_frequency' => 'instantly',
    ]])->save();
    $reminder = CanvasReminder::factory()->create([
        'canvas_id' => $canvas->id,
        'email' => $recipient->email,
        'send_at' => now()->subMinute(),
        'created_by_user_id' => $owner->id,
    ]);

    (new SendCanvasReminderJob($reminder))->handle();

    Notification::assertSentTo($recipient, CanvasDeadlineReminderNotification::class, function ($notification) use ($recipient): bool {
        expect($notification->via($recipient))->toContain('database', 'mail')
            ->not->toContain('broadcast')
            ->and(json_encode($notification->toArray($recipient)))->not->toContain($recipient->email);

        return true;
    });
    expect($reminder->refresh()->sent_at)->not->toBeNull();

    Notification::fake();
    $recipient->forceFill(['notification_preferences' => [
        'email_notifications_enabled' => false,
        'email_notification_frequency' => 'instantly',
    ]])->save();
    $mutedReminder = CanvasReminder::factory()->create([
        'canvas_id' => $canvas->id,
        'email' => $recipient->email,
        'send_at' => now()->subMinute(),
        'created_by_user_id' => $owner->id,
    ]);

    (new SendCanvasReminderJob($mutedReminder))->handle();

    Notification::assertNothingSent();
    expect($mutedReminder->refresh()->cancelled_at)->not->toBeNull()
        ->and($mutedReminder->sent_at)->toBeNull();
});

test('review completion notification email channel follows immediate and muted preferences', function () {
    Notification::fake();
    [, , $canvas, $reviewer, $owner] = createCommentableCanvas('admin');
    $owner->forceFill(['notification_preferences' => [
        'email_notifications_enabled' => true,
        'email_notification_frequency' => 'instantly',
    ]])->save();

    $this->actingAs($reviewer)->post(route('canvases.review.finish', $canvas->public_id))->assertRedirect();

    Notification::assertSentTo($owner, CanvasReviewDecisionNotification::class, fn ($notification): bool => in_array('mail', $notification->via($owner), true));

    Notification::fake();
    [, , $mutedCanvas, $mutedReviewer, $mutedOwner] = createCommentableCanvas('admin');
    $mutedOwner->forceFill(['notification_preferences' => [
        'email_notifications_enabled' => false,
        'email_notification_frequency' => 'instantly',
    ]])->save();

    $this->actingAs($mutedReviewer)->post(route('canvases.review.finish', $mutedCanvas->public_id))->assertRedirect();

    Notification::assertSentTo($mutedOwner, CanvasReviewDecisionNotification::class, fn ($notification): bool => ! in_array('mail', $notification->via($mutedOwner), true)
        && in_array('database', $notification->via($mutedOwner), true));
});

test('deadline reminder job cancels after creator access is revoked and email uses public canvas id', function () {
    Mail::fake();
    [, , $canvas, $owner] = createCommentableCanvas();
    $canvas->forceFill(['feedback_deadline_at' => now()->addDay()])->save();
    $reminder = CanvasReminder::factory()->create([
        'canvas_id' => $canvas->id,
        'email' => 'external-client@example.test',
        'send_at' => now()->subMinute(),
        'created_by_user_id' => $owner->id,
    ]);
    $rendered = (new CanvasFeedbackReminderMail($reminder->load('canvas.workspace')))->render();

    expect($rendered)->toContain($canvas->public_id)
        ->not->toContain('/c/'.$canvas->id.'"');

    $canvas->workspace->members()->where('user_id', $owner->id)->delete();
    (new SendCanvasReminderJob($reminder))->handle();

    Mail::assertNothingSent();
    expect($reminder->refresh()->cancelled_at)->not->toBeNull();
});

test('notification job failure telemetry excludes recipients payloads and exception messages', function () {
    [, , $canvas, $owner] = createCommentableCanvas();
    $reminder = CanvasReminder::factory()->create([
        'canvas_id' => $canvas->id,
        'email' => 'private-recipient@example.test',
        'created_by_user_id' => $owner->id,
    ]);
    Log::spy();

    (new SendCanvasReminderJob($reminder))->failed(
        new RuntimeException('secret failure for private-recipient@example.test'),
    );
    (new SendUserNotificationDigestJob($owner->id))->failed(
        new RuntimeException('secret digest body'),
    );

    Log::shouldHaveReceived('info')->twice()->with(
        'notification.delivery.metric',
        Mockery::on(function (array $context) use ($canvas, $reminder, $owner): bool {
            $serialized = json_encode($context);

            expect($context['outcome'])->toBe('failed')
                ->and($context['exception_class'])->toBe(RuntimeException::class)
                ->and($serialized)->not->toContain('private-recipient@example.test')
                ->not->toContain('secret failure')
                ->not->toContain('secret digest body')
                ->and($context)->not->toHaveKeys(['user_id', 'canvas_id', 'reminder_id', 'email', 'body']);

            if ($context['delivery_type'] === 'deadline_reminder') {
                expect($context['canvas_public_id'])->toBe($canvas->public_id)
                    ->and($context['reminder_public_id'])->toBe($reminder->public_id);
            } else {
                expect($context['user_public_id'])->toBe($owner->public_id);
            }

            return true;
        }),
    );
});
