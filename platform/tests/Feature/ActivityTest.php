<?php

use App\Models\Activity;
use App\Models\Canvas;
use App\Models\CommentThread;
use App\Models\GuestIdentity;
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
    // The thread's canvas is in the same workspace, as in real data: the feed only shows activity about
    // canvases the viewer can see.
    $canvas = Canvas::factory()->create([
        'workspace_id' => $workspace->id,
        'project_id' => null,
        'created_by_user_id' => $user->id,
    ]);
    $thread = CommentThread::factory()->create([
        'workspace_id' => $workspace->id,
        'canvas_id' => $canvas->id,
        'project_id' => null,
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

test('activity page presents guest review decisions without exposing guest email or decision note', function () {
    [$workspace, , $canvas, $owner] = createCommentableCanvas();
    $guest = GuestIdentity::query()->create([
        'canvas_id' => $canvas->id,
        'display_name' => 'Client Reviewer',
        'email' => 'private-client@example.test',
        'browser_token_hash' => hash('sha256', 'guest-activity-test-token'),
    ]);

    Activity::query()->create([
        'workspace_id' => $workspace->id,
        'actor_user_id' => null,
        'guest_identity_id' => $guest->id,
        'subject_type' => Canvas::class,
        'subject_id' => $canvas->id,
        'event_type' => 'review.changes_requested',
        'properties' => [
            'canvas_public_id' => $canvas->public_id,
            'outcome' => 'changes_requested',
            'note' => 'Do not expose this decision note.',
            'guest_email' => $guest->email,
        ],
    ]);

    $response = $this->actingAs($owner)->get(route('activity'));

    $response->assertInertia(fn (AssertableInertia $page) => $page
        ->where('activities.0.label', 'Requested changes on the canvas review')
        ->where('activities.0.actor.name', 'Client Reviewer')
        ->where('activities.0.actor.email', null)
        ->where('activities.0.context.canvas_public_id', $canvas->public_id)
        ->where('activities.0.properties.outcome', 'changes_requested')
        ->missing('activities.0.properties.note')
        ->missing('activities.0.properties.guest_email'));

    expect($response->getContent())
        ->not->toContain('private-client@example.test')
        ->not->toContain('Do not expose this decision note.');
});
