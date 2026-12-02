<?php

use App\Models\Canvas;
use App\Models\CanvasInvitation;
use App\Models\CanvasReviewDecision;
use App\Models\GuestIdentity;

test('managers see reviewer progress, setup suggestions and recent activity', function () {
    [, , $canvas, , $owner] = createCommentableCanvas();
    $canvas->forceFill(['status' => Canvas::STATUS_ACTIVE])->save();

    CanvasInvitation::query()->create([
        'canvas_id' => $canvas->id,
        'email' => 'waiting@client.test',
        'token_hash' => hash('sha256', 'invite-a'),
        'invited_by_user_id' => $owner->id,
        'expires_at' => now()->addWeek(),
    ]);
    CanvasInvitation::query()->create([
        'canvas_id' => $canvas->id,
        'email' => 'approver@client.test',
        'token_hash' => hash('sha256', 'invite-b'),
        'invited_by_user_id' => $owner->id,
        'expires_at' => now()->addWeek(),
        'accepted_at' => now(),
    ]);
    $approver = GuestIdentity::query()->create([
        'canvas_id' => $canvas->id,
        'display_name' => 'Approving Client',
        'email' => 'approver@client.test',
        'browser_token_hash' => hash('sha256', 'browser-b'),
        'last_seen_at' => now(),
    ]);
    CanvasReviewDecision::query()->create([
        'workspace_id' => $canvas->workspace_id,
        'canvas_id' => $canvas->id,
        'canvas_version_id' => $canvas->versions()->firstOrFail()->id,
        'guest_identity_id' => $approver->id,
        'outcome' => 'approved',
    ]);

    $response = $this->actingAs($owner)->getJson(route('canvases.review.next-steps', $canvas->public_id))->assertOk();

    $reviewers = collect($response->json('reviewers'))->keyBy('email');
    expect($reviewers['waiting@client.test']['status'])->toBe('invited')
        ->and($reviewers['approver@client.test']['status'])->toBe('approved')
        ->and($reviewers['approver@client.test']['name'])->toBe('Approving Client')
        ->and($response->json('summary'))->toBe('Waiting on 1 reviewer to leave feedback.')
        ->and(collect($response->json('suggestions'))->firstWhere('key', 'invite')['done'])->toBeTrue()
        ->and(collect($response->json('suggestions'))->firstWhere('key', 'deadline')['done'])->toBeFalse();
});

test('next steps are limited to people who can manage the canvas', function () {
    [, , $canvas] = createCommentableCanvas();

    $this->actingAs(createOutsider())->getJson(route('canvases.review.next-steps', $canvas->public_id))->assertForbidden();
    auth()->logout();
    $this->getJson(route('canvases.review.next-steps', $canvas->public_id))->assertUnauthorized();
});
