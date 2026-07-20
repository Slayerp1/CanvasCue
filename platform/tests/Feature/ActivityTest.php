<?php

use App\Models\Activity;
use App\Models\CommentThread;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use Inertia\Testing\AssertableInertia;

test('guests are redirected away from activity page', function () {
    $this->get(route('activity'))->assertRedirect('/login');
});

test('activity page lists latest current workspace activity', function () {
    $user = User::factory()->create(['name' => 'Chetan Reviewer']);
    $workspace = Workspace::factory()->create(['owner_user_id' => $user->id]);
    $workspace->members()->create([
        'user_id' => $user->id,
        'role' => WorkspaceMember::ROLE_OWNER,
        'joined_at' => now(),
    ]);
    $thread = CommentThread::factory()->create([
        'workspace_id' => $workspace->id,
        'created_by_user_id' => $user->id,
    ]);

    Activity::query()->create([
        'workspace_id' => $workspace->id,
        'actor_user_id' => $user->id,
        'subject_type' => $thread->getMorphClass(),
        'subject_id' => $thread->id,
        'event_type' => 'comment_thread.status_updated',
        'properties' => [
            'thread_public_id' => $thread->public_id,
            'previous_status' => CommentThread::STATUS_OPEN,
            'status' => CommentThread::STATUS_IN_PROGRESS,
        ],
    ]);

    $this
        ->actingAs($user)
        ->get(route('activity'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('activity')
            ->where('activityCount', 1)
            ->where('activities.0.eventType', 'comment_thread.status_updated')
            ->where('activities.0.label', 'Updated thread status')
            ->where('activities.0.actor.name', 'Chetan Reviewer')
            ->where('activities.0.context', null)
            ->missing('activities.0.properties.thread_public_id')
            ->where('activities.0.properties.previous_status', CommentThread::STATUS_OPEN)
            ->where('activities.0.properties.status', CommentThread::STATUS_IN_PROGRESS)
        );
});

test('activity page does not expose another workspace activity', function () {
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['owner_user_id' => $user->id]);
    $workspace->members()->create([
        'user_id' => $user->id,
        'role' => WorkspaceMember::ROLE_OWNER,
        'joined_at' => now(),
    ]);
    $otherWorkspace = Workspace::factory()->create();
    $otherThread = CommentThread::factory()->create([
        'workspace_id' => $otherWorkspace->id,
    ]);

    Activity::query()->create([
        'workspace_id' => $otherWorkspace->id,
        'actor_user_id' => null,
        'subject_type' => $otherThread->getMorphClass(),
        'subject_id' => $otherThread->id,
        'event_type' => 'comment_thread.created',
        'properties' => [
            'thread_public_id' => $otherThread->public_id,
        ],
    ]);

    $this
        ->actingAs($user)
        ->get(route('activity'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('activityCount', 0)
            ->where('activities', [])
        );
});

test('activity page exposes only safe activity properties', function () {
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['owner_user_id' => $user->id]);
    $workspace->members()->create([
        'user_id' => $user->id,
        'role' => WorkspaceMember::ROLE_OWNER,
        'joined_at' => now(),
    ]);
    $thread = CommentThread::factory()->create([
        'workspace_id' => $workspace->id,
        'created_by_user_id' => $user->id,
    ]);

    Activity::query()->create([
        'workspace_id' => $workspace->id,
        'actor_user_id' => $user->id,
        'subject_type' => $thread->getMorphClass(),
        'subject_id' => $thread->id,
        'event_type' => 'comment.created',
        'properties' => [
            'thread_public_id' => $thread->public_id,
            'body' => 'This private comment body must not be exposed.',
            'internal_user_id' => $user->id,
        ],
    ]);

    $this
        ->actingAs($user)
        ->get(route('activity'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->missing('activities.0.properties.thread_public_id')
            ->missing('activities.0.properties.body')
            ->missing('activities.0.properties.internal_user_id')
        );
});
