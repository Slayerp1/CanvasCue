<?php

use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use Illuminate\Support\Facades\Gate;

function addWorkspaceMember(Workspace $workspace, User $user, string $role): void
{
    $workspace->members()->create([
        'user_id' => $user->id,
        'role' => $role,
        'joined_at' => now(),
    ]);
}

test('owner can view manage invite and delete workspace', function () {
    $owner = User::factory()->create();
    $workspace = Workspace::factory()->create(['owner_user_id' => $owner->id]);

    addWorkspaceMember($workspace, $owner, WorkspaceMember::ROLE_OWNER);

    expect(Gate::forUser($owner)->allows('view', $workspace))->toBeTrue()
        ->and(Gate::forUser($owner)->allows('update', $workspace))->toBeTrue()
        ->and(Gate::forUser($owner)->allows('invite', $workspace))->toBeTrue()
        ->and(Gate::forUser($owner)->allows('manageMembers', $workspace))->toBeTrue()
        ->and(Gate::forUser($owner)->allows('delete', $workspace))->toBeTrue();
});

test('admin can manage workspace but cannot delete it', function () {
    $owner = User::factory()->create();
    $admin = User::factory()->create();
    $workspace = Workspace::factory()->create(['owner_user_id' => $owner->id]);

    addWorkspaceMember($workspace, $admin, WorkspaceMember::ROLE_ADMIN);

    expect(Gate::forUser($admin)->allows('view', $workspace))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('update', $workspace))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('invite', $workspace))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('manageMembers', $workspace))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('delete', $workspace))->toBeFalse();
});

test('member can view workspace but cannot manage it', function () {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $workspace = Workspace::factory()->create(['owner_user_id' => $owner->id]);

    addWorkspaceMember($workspace, $member, WorkspaceMember::ROLE_MEMBER);

    expect(Gate::forUser($member)->allows('view', $workspace))->toBeTrue()
        ->and(Gate::forUser($member)->allows('update', $workspace))->toBeFalse()
        ->and(Gate::forUser($member)->allows('invite', $workspace))->toBeFalse()
        ->and(Gate::forUser($member)->allows('manageMembers', $workspace))->toBeFalse()
        ->and(Gate::forUser($member)->allows('delete', $workspace))->toBeFalse();
});

test('reviewer can view workspace but cannot manage it', function () {
    $owner = User::factory()->create();
    $reviewer = User::factory()->create();
    $workspace = Workspace::factory()->create(['owner_user_id' => $owner->id]);

    addWorkspaceMember($workspace, $reviewer, WorkspaceMember::ROLE_REVIEWER);

    expect(Gate::forUser($reviewer)->allows('view', $workspace))->toBeTrue()
        ->and(Gate::forUser($reviewer)->allows('update', $workspace))->toBeFalse()
        ->and(Gate::forUser($reviewer)->allows('invite', $workspace))->toBeFalse()
        ->and(Gate::forUser($reviewer)->allows('manageMembers', $workspace))->toBeFalse()
        ->and(Gate::forUser($reviewer)->allows('delete', $workspace))->toBeFalse();
});

test('outsider cannot access another workspace', function () {
    $owner = User::factory()->create();
    $outsider = User::factory()->create();
    $workspace = Workspace::factory()->create(['owner_user_id' => $owner->id]);

    addWorkspaceMember($workspace, $owner, WorkspaceMember::ROLE_OWNER);

    expect($outsider->belongsToWorkspace($workspace))->toBeFalse()
        ->and($workspace->hasMember($outsider))->toBeFalse()
        ->and(Gate::forUser($outsider)->allows('view', $workspace))->toBeFalse()
        ->and(Gate::forUser($outsider)->allows('update', $workspace))->toBeFalse()
        ->and(Gate::forUser($outsider)->allows('invite', $workspace))->toBeFalse()
        ->and(Gate::forUser($outsider)->allows('manageMembers', $workspace))->toBeFalse()
        ->and(Gate::forUser($outsider)->allows('delete', $workspace))->toBeFalse();
});
