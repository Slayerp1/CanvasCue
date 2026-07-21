<?php

use App\Models\Canvas;
use App\Models\Project;
use App\Models\RenderJob;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use Inertia\Testing\AssertableInertia;

function createVisibleCanvas(string $role = WorkspaceMember::ROLE_OWNER): array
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
        'name' => 'Website Redesign',
    ]);
    $canvas = Canvas::factory()->create([
        'workspace_id' => $workspace->id,
        'project_id' => $project->id,
        'created_by_user_id' => $owner->id,
        'title' => 'Homepage Review',
        'normalized_url' => 'https://example.com/',
    ]);

    return [$workspace, $project, $canvas, $user, $owner];
}

test('authorized user can view canvas placeholder page', function () {
    [$workspace, $project, $canvas, $owner] = createVisibleCanvas();
    RenderJob::factory()->create([
        'workspace_id' => $workspace->id,
        'canvas_id' => $canvas->id,
        'type' => RenderJob::TYPE_THUMBNAIL,
        'status' => RenderJob::STATUS_QUEUED,
        'target_url' => 'https://example.com/',
    ]);

    $this
        ->actingAs($owner)
        ->get(route('canvases.show', $canvas->public_id))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('canvases/show')
            ->where('canvas.title', 'Homepage Review')
            ->where('canvas.normalizedUrl', 'https://example.com/')
            ->where('canvas.project.name', $project->name)
            ->where('canvas.workspace.name', $workspace->name)
            ->where('canvas.renderJobs.0.status', RenderJob::STATUS_QUEUED)
        );
});

test('authorized user can view review surface shell', function () {
    [$workspace, $project, $canvas, $owner] = createVisibleCanvas();
    RenderJob::factory()->create([
        'workspace_id' => $workspace->id,
        'canvas_id' => $canvas->id,
        'type' => RenderJob::TYPE_THUMBNAIL,
        'status' => RenderJob::STATUS_SUCCEEDED,
        'target_url' => 'https://example.com/',
        'result' => [
            'final_url' => 'https://example.com/final',
            'title' => 'Example',
            'timing_ms' => 120,
        ],
    ]);

    $this
        ->actingAs($owner)
        ->get(route('canvases.review', $canvas->public_id))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('canvases/review')
            ->where('canvas.title', 'Homepage Review')
            ->where('canvas.normalizedUrl', 'https://example.com/')
            ->where('canvas.project.name', $project->name)
            ->where('canvas.workspace.name', $workspace->name)
            ->where('canvas.review.mode', 'browse')
            ->where('canvas.review.viewport', 'desktop')
            ->where('canvas.review.target.strategy', 'direct_iframe_pending')
            ->where('canvas.review.target.status', RenderJob::STATUS_SUCCEEDED)
            ->where('canvas.review.target.finalUrl', 'https://example.com/final')
            ->where('canvas.review.target.iframe.state', 'not_enabled')
            ->where('canvas.review.target.iframe.canAttempt', false)
            ->where('canvas.review.target.iframe.src', null)
            ->where('canvas.review.target.iframe.reason', 'fixture_coverage_required')
            ->where('canvas.review.target.iframe.sandbox.0', 'allow-same-origin')
            ->where('canvas.review.counts.totalThreads', 0)
            ->where('canvas.review.viewportPresets.0.id', 'desktop')
            ->where('canvas.review.viewportPresets.1.id', 'tablet')
            ->where('canvas.review.viewportPresets.2.id', 'mobile')
        );
});

test('review surface shell can show local fixture iframe candidate state', function () {
    [, , $canvas, $owner] = createVisibleCanvas();
    $canvas->forceFill([
        'normalized_url' => 'http://127.0.0.1:8787/static-frame-allowed',
        'settings' => [
            'review_surface' => [
                'iframe' => [
                    'state' => 'candidate',
                    'canAttempt' => true,
                    'reason' => 'headers_allow_direct_iframe_candidate',
                    'safeMessage' => 'No iframe-blocking response headers were detected.',
                ],
            ],
        ],
    ])->save();

    $this
        ->actingAs($owner)
        ->get(route('canvases.review', $canvas->public_id))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('canvas.review.target.iframe.state', 'candidate')
            ->where('canvas.review.target.iframe.canAttempt', true)
            ->where('canvas.review.target.iframe.src', 'http://127.0.0.1:8787/static-frame-allowed')
            ->where('canvas.review.target.iframe.reason', 'headers_allow_direct_iframe_candidate')
        );
});

test('review surface shell can show local fixture iframe blocked state', function () {
    [, , $canvas, $owner] = createVisibleCanvas();
    $canvas->forceFill([
        'normalized_url' => 'http://localhost:8787/x-frame-deny',
        'settings' => [
            'review_surface' => [
                'iframe' => [
                    'state' => 'blocked',
                    'canAttempt' => false,
                    'reason' => 'x_frame_options_deny',
                    'safeMessage' => 'The target page blocks iframe embedding with X-Frame-Options: DENY.',
                ],
            ],
        ],
    ])->save();

    $this
        ->actingAs($owner)
        ->get(route('canvases.review', $canvas->public_id))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('canvas.review.target.iframe.state', 'blocked')
            ->where('canvas.review.target.iframe.canAttempt', false)
            ->where('canvas.review.target.iframe.src', null)
            ->where('canvas.review.target.iframe.reason', 'x_frame_options_deny')
        );
});

test('review surface shell can show stored public iframe candidate state', function () {
    [, , $canvas, $owner] = createVisibleCanvas();
    $canvas->forceFill([
        'normalized_url' => 'https://example.com/',
        'settings' => [
            'review_surface' => [
                'iframe' => [
                    'state' => 'candidate',
                    'canAttempt' => true,
                    'reason' => 'headers_allow_direct_iframe_candidate',
                    'safeMessage' => 'No iframe-blocking response headers were detected.',
                    'checkedUrl' => 'https://example.com/',
                    'scope' => 'public_url',
                ],
            ],
        ],
    ])->save();

    $this
        ->actingAs($owner)
        ->get(route('canvases.review', $canvas->public_id))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('canvas.review.target.iframe.state', 'candidate')
            ->where('canvas.review.target.iframe.canAttempt', true)
            ->where('canvas.review.target.iframe.src', 'https://example.com/')
            ->where('canvas.review.target.iframe.reason', 'headers_allow_direct_iframe_candidate')
        );
});

test('reviewer can view canvas placeholder page', function () {
    [, , $canvas, $reviewer] = createVisibleCanvas(WorkspaceMember::ROLE_REVIEWER);

    $this
        ->actingAs($reviewer)
        ->get(route('canvases.show', $canvas->public_id))
        ->assertOk();
});

test('reviewer can view review surface shell', function () {
    [, , $canvas, $reviewer] = createVisibleCanvas(WorkspaceMember::ROLE_REVIEWER);

    $this
        ->actingAs($reviewer)
        ->get(route('canvases.review', $canvas->public_id))
        ->assertOk();
});

test('outsider cannot view canvas placeholder page', function () {
    [, , $canvas] = createVisibleCanvas();
    $outsider = User::factory()->create();

    $this
        ->actingAs($outsider)
        ->get(route('canvases.show', $canvas->public_id))
        ->assertForbidden();
});

test('outsider cannot view review surface shell', function () {
    [, , $canvas] = createVisibleCanvas();
    $outsider = User::factory()->create();

    $this
        ->actingAs($outsider)
        ->get(route('canvases.review', $canvas->public_id))
        ->assertForbidden();
});
