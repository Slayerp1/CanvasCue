<?php

use App\Models\User;
use App\Notifications\CommentThreadActivityNotification;
use Illuminate\Notifications\DatabaseNotification;
use Inertia\Testing\AssertableInertia;

test('guests are redirected away from notifications page', function () {
    $this->get(route('notifications.index'))->assertRedirect('/login');
});

test('notifications page lists authenticated users notifications', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();

    DatabaseNotification::query()->create([
        'id' => '11111111-1111-4111-8111-111111111111',
        'type' => CommentThreadActivityNotification::class,
        'notifiable_type' => $user->getMorphClass(),
        'notifiable_id' => $user->id,
        'data' => [
            'label' => 'New reply on a comment thread',
            'event_type' => 'comment.created',
            'actor_name' => 'Reviewer One',
            'canvas_public_id' => '01KCANVAS000000000000000000',
            'thread_public_id' => '01KTHREAD000000000000000000',
            'properties' => [
                'comment_public_id' => '01KCOMMENT0000000000000000',
                'body' => 'Do not expose this.',
            ],
        ],
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DatabaseNotification::query()->create([
        'id' => '22222222-2222-4222-8222-222222222222',
        'type' => CommentThreadActivityNotification::class,
        'notifiable_type' => $otherUser->getMorphClass(),
        'notifiable_id' => $otherUser->id,
        'data' => [
            'label' => 'Other user notification',
            'event_type' => 'comment.created',
        ],
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this
        ->actingAs($user)
        ->get(route('notifications.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('notifications')
            ->where('unreadNotificationCount', 1)
            ->where('notifications.0.id', '11111111-1111-4111-8111-111111111111')
            ->where('notifications.0.label', 'New reply on a comment thread')
            ->where('notifications.0.actorName', 'Reviewer One')
            ->where('notifications.0.canvasId', '01KCANVAS000000000000000000')
            ->where('notifications.0.threadId', '01KTHREAD000000000000000000')
            ->where('notifications.0.properties.comment_public_id', '01KCOMMENT0000000000000000')
            ->missing('notifications.0.properties.body')
            ->missing('notifications.1')
        );
});

test('authenticated user can mark own notification as read', function () {
    $user = User::factory()->create();
    $notification = DatabaseNotification::query()->create([
        'id' => '33333333-3333-4333-8333-333333333333',
        'type' => CommentThreadActivityNotification::class,
        'notifiable_type' => $user->getMorphClass(),
        'notifiable_id' => $user->id,
        'data' => [
            'label' => 'Comment thread status updated',
            'event_type' => 'comment_thread.status_updated',
        ],
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this
        ->actingAs($user)
        ->post(route('notifications.read', $notification->id))
        ->assertRedirect()
        ->assertSessionHas('status', 'notification-marked-read');

    expect($notification->refresh()->read_at)->not->toBeNull();
});

test('authenticated user cannot mark another users notification as read', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $notification = DatabaseNotification::query()->create([
        'id' => '44444444-4444-4444-8444-444444444444',
        'type' => CommentThreadActivityNotification::class,
        'notifiable_type' => $otherUser->getMorphClass(),
        'notifiable_id' => $otherUser->id,
        'data' => [
            'label' => 'Other notification',
            'event_type' => 'comment.created',
        ],
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this
        ->actingAs($user)
        ->post(route('notifications.read', $notification->id))
        ->assertForbidden();

    expect($notification->refresh()->read_at)->toBeNull();
});
