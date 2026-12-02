<?php

use App\Broadcasting\CanvasChannel;
use App\Broadcasting\WorkspaceChannel;
use App\Models\Project;
use App\Models\WorkspaceMember;

test('workspace members can join a workspace channel with a minimal presence identity', function () {
    [$workspace, , , $member] = createCommentableCanvas(WorkspaceMember::ROLE_MEMBER);

    $identity = app(WorkspaceChannel::class)->join($member, $workspace->public_id);

    expect($identity)->toBe([
        'id' => $member->public_id,
        'name' => $member->name,
    ])->not->toHaveKey('email');
});

test('users outside a workspace cannot join its workspace channel', function () {
    [$workspace] = createCommentableCanvas();

    expect(app(WorkspaceChannel::class)->join(createOutsider(), $workspace->public_id))->toBeFalse();
});

test('authorized reviewers can join a canvas channel with a minimal presence identity', function () {
    [, , $canvas, $reviewer] = createCommentableCanvas(WorkspaceMember::ROLE_MEMBER);

    $identity = app(CanvasChannel::class)->join($reviewer, $canvas->public_id);

    expect($identity)->toBe([
        'id' => $reviewer->public_id,
        'name' => $reviewer->name,
    ])->not->toHaveKey('email');
});

test('workspace membership alone cannot authorize a restricted canvas channel', function () {
    [, $project, $canvas, $reviewer] = createCommentableCanvas(WorkspaceMember::ROLE_MEMBER);
    $project->forceFill(['visibility' => Project::VISIBILITY_RESTRICTED])->save();

    expect(app(CanvasChannel::class)->join($reviewer, $canvas->public_id))->toBeFalse();

    $project->members()->attach($reviewer->id);

    expect(app(CanvasChannel::class)->join($reviewer, $canvas->public_id))->toBe([
        'id' => $reviewer->public_id,
        'name' => $reviewer->name,
    ]);
});

test('users outside the tenant and unknown public ids cannot join realtime channels', function () {
    [$workspace, , $canvas] = createCommentableCanvas();
    $outsider = createOutsider();

    expect(app(CanvasChannel::class)->join($outsider, $canvas->public_id))->toBeFalse()
        ->and(app(WorkspaceChannel::class)->join($outsider, $workspace->public_id))->toBeFalse()
        ->and(app(CanvasChannel::class)->join($outsider, '01INVALIDCANVASPUBLICID'))->toBeFalse()
        ->and(app(WorkspaceChannel::class)->join($outsider, '01INVALIDWORKSPACEID'))->toBeFalse();
});

test('channel identities never expose sequential ids or email addresses', function () {
    [$workspace, , $canvas, $reviewer] = createCommentableCanvas(WorkspaceMember::ROLE_MEMBER);

    foreach ([
        app(CanvasChannel::class)->join($reviewer, $canvas->public_id),
        app(WorkspaceChannel::class)->join($reviewer, $workspace->public_id),
    ] as $identity) {
        expect($identity)->toBeArray()
            ->not->toHaveKey('email')
            ->not->toHaveKey('user_id')
            ->and($identity['id'])->toBe($reviewer->public_id)
            ->and($identity['id'])->not->toBe((string) $reviewer->id);
    }
});
