<?php

use App\Models\Canvas;
use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;

function createFixtureRefreshCanvas(string $role = WorkspaceMember::ROLE_OWNER, string $url = 'http://127.0.0.1:8787/static-frame-allowed'): array
{
    $owner = User::factory()->create();
    $user = $role === WorkspaceMember::ROLE_OWNER ? $owner : User::factory()->create();
    $workspace = Workspace::factory()->create(['owner_user_id' => $owner->id]);

    $workspace->members()->create([
        'user_id' => $owner->id,
        'role' => WorkspaceMember::ROLE_OWNER,
        'joined_at' => now(),
    ]);

    if ($user->isNot($owner)) {
        $workspace->members()->create([
            'user_id' => $user->id,
            'role' => $role,
            'joined_at' => now(),
        ]);
    }

    $project = Project::factory()->create([
        'workspace_id' => $workspace->id,
        'created_by_user_id' => $owner->id,
    ]);
    $canvas = Canvas::factory()->create([
        'workspace_id' => $workspace->id,
        'project_id' => $project->id,
        'created_by_user_id' => $owner->id,
        'normalized_url' => $url,
        'settings' => [],
    ]);

    return [$workspace, $project, $canvas, $user, $owner];
}

test('authorized local developer can refresh fixture iframe compatibility', function () {
    [, , $canvas, $owner] = createFixtureRefreshCanvas();

    Http::fake([
        'http://127.0.0.1:8787/static-frame-allowed' => Http::response('<html>not stored</html>', 200),
    ]);

    $this
        ->actingAs($owner)
        ->from(route('canvases.review', $canvas->public_id))
        ->post(route('canvases.review.fixture-iframe.refresh', $canvas->public_id))
        ->assertRedirect(route('canvases.review', $canvas->public_id))
        ->assertSessionHas('status', 'fixture-iframe-refreshed');

    $iframe = $canvas->refresh()->settings['review_surface']['iframe'];

    expect($iframe['state'])->toBe('candidate')
        ->and($iframe['canAttempt'])->toBeTrue()
        ->and($iframe['reason'])->toBe('headers_allow_direct_iframe_candidate')
        ->and($iframe['checkedUrl'])->toBe('http://127.0.0.1:8787/static-frame-allowed');
});

test('review page exposes fixture refresh capability only to users who can update the canvas', function () {
    [, , $ownerCanvas, $owner] = createFixtureRefreshCanvas();
    [, , $reviewerCanvas, $reviewer] = createFixtureRefreshCanvas(WorkspaceMember::ROLE_REVIEWER);

    $this
        ->actingAs($owner)
        ->get(route('canvases.review', $ownerCanvas->public_id))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('canvas.review.capabilities.refreshFixtureIframe', true)
        );

    $this
        ->actingAs($reviewer)
        ->get(route('canvases.review', $reviewerCanvas->public_id))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('canvas.review.capabilities.refreshFixtureIframe', false)
        );
});

test('reviewer and outsider cannot refresh fixture iframe compatibility', function () {
    [, , $canvas, $reviewer] = createFixtureRefreshCanvas(WorkspaceMember::ROLE_REVIEWER);
    $outsider = User::factory()->create();

    $this
        ->actingAs($reviewer)
        ->post(route('canvases.review.fixture-iframe.refresh', $canvas->public_id))
        ->assertForbidden();

    $this
        ->actingAs($outsider)
        ->post(route('canvases.review.fixture-iframe.refresh', $canvas->public_id))
        ->assertForbidden();
});

test('fixture iframe refresh rejects non fixture canvas targets', function () {
    [, , $canvas, $owner] = createFixtureRefreshCanvas(url: 'https://example.com/');

    $this
        ->actingAs($owner)
        ->from(route('canvases.review', $canvas->public_id))
        ->post(route('canvases.review.fixture-iframe.refresh', $canvas->public_id))
        ->assertRedirect(route('canvases.review', $canvas->public_id))
        ->assertSessionHasErrors('target_url');

    expect($canvas->refresh()->settings)->toBe([]);
});
