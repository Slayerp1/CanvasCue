<?php

use App\Broadcasting\CanvasChannel;
use App\Broadcasting\WorkspaceChannel;
use App\Domain\Realtime\Contracts\TerminatesRealtimeConnections;
use App\Domain\Realtime\Services\ReverbConnectionTerminator;
use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use Illuminate\Broadcasting\Broadcasters\PusherBroadcaster;
use Illuminate\Broadcasting\BroadcastManager;
use Pusher\Pusher;

test('realtime termination calls the configured Reverb user disconnect endpoint with a public id', function () {
    $user = User::factory()->create();
    $pusher = Mockery::mock(Pusher::class);
    $pusher
        ->shouldReceive('terminateUserConnections')
        ->once()
        ->with($user->public_id)
        ->andReturn((object) []);
    $broadcaster = Mockery::mock(PusherBroadcaster::class);
    $broadcaster->shouldReceive('getPusher')->once()->andReturn($pusher);
    $broadcasts = Mockery::mock(BroadcastManager::class);
    $broadcasts->shouldReceive('connection')->once()->with('reverb')->andReturn($broadcaster);
    config(['broadcasting.default' => 'reverb']);

    (new ReverbConnectionTerminator($broadcasts))->terminate($user);
});

test('realtime termination is a no-op when websocket broadcasting is disabled', function () {
    $broadcasts = Mockery::mock(BroadcastManager::class);
    $broadcasts->shouldNotReceive('connection');
    config(['broadcasting.default' => 'log']);

    (new ReverbConnectionTerminator($broadcasts))->terminate(User::factory()->create());
});

test('restricting a project terminates connections for members who lost access', function () {
    [$workspace, $project, $canvas, $member, $owner] = createCommentableCanvas(WorkspaceMember::ROLE_MEMBER);
    $project->forceFill([
        'visibility' => Project::VISIBILITY_WORKSPACE,
    ])->save();
    $terminator = Mockery::mock(TerminatesRealtimeConnections::class);
    $terminator
        ->shouldReceive('terminate')
        ->once()
        ->withArgs(fn (User $user): bool => $user->is($member));
    app()->instance(TerminatesRealtimeConnections::class, $terminator);

    $this
        ->actingAs($owner)
        ->patch(route('projects.update', $project->public_id), [
            'name' => $project->name,
            'visibility' => Project::VISIBILITY_RESTRICTED,
            'member_ids' => [],
        ])
        ->assertRedirect(route('dashboard'));

    expect($project->refresh()->visibility)->toBe(Project::VISIBILITY_RESTRICTED)
        ->and($project->members()->where('user_id', $owner->id)->exists())->toBeTrue()
        ->and($project->members()->where('user_id', $member->id)->exists())->toBeFalse()
        ->and(app(CanvasChannel::class)->join($member, $canvas->public_id))->toBeFalse();
});

test('retained restricted project members are not disconnected', function () {
    [, $project, , $member, $owner] = createCommentableCanvas(WorkspaceMember::ROLE_MEMBER);
    $project->forceFill([
        'visibility' => Project::VISIBILITY_RESTRICTED,
    ])->save();
    $project->members()->attach([$owner->id, $member->id]);
    $terminator = Mockery::mock(TerminatesRealtimeConnections::class);
    $terminator->shouldNotReceive('terminate');
    app()->instance(TerminatesRealtimeConnections::class, $terminator);

    $this
        ->actingAs($owner)
        ->patch(route('projects.update', $project->public_id), [
            'name' => $project->name,
            'visibility' => Project::VISIBILITY_RESTRICTED,
            'member_ids' => [$member->public_id],
        ])
        ->assertRedirect(route('dashboard'));
});

test('deleting a workspace terminates connections for all former members', function () {
    $owner = User::factory()->create();
    $workspaceToDelete = Workspace::factory()->create(['owner_user_id' => $owner->id]);
    $workspaceToKeep = Workspace::factory()->create(['owner_user_id' => $owner->id]);
    foreach ([$workspaceToDelete, $workspaceToKeep] as $workspace) {
        $workspace->members()->create([
            'user_id' => $owner->id,
            'role' => WorkspaceMember::ROLE_OWNER,
            'joined_at' => now(),
        ]);
    }
    $terminator = Mockery::mock(TerminatesRealtimeConnections::class);
    $terminator
        ->shouldReceive('terminate')
        ->once()
        ->withArgs(fn (User $user): bool => $user->is($owner));
    app()->instance(TerminatesRealtimeConnections::class, $terminator);

    $this
        ->actingAs($owner)
        ->delete(route('workspaces.destroy', $workspaceToDelete->public_id))
        ->assertRedirect();

    $this->assertSoftDeleted($workspaceToDelete);
    expect(app(WorkspaceChannel::class)->join($owner, $workspaceToDelete->public_id))->toBeFalse();
});
