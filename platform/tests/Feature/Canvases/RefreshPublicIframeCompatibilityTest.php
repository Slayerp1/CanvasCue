<?php

use App\Models\User;
use App\Models\WorkspaceMember;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;

test('authorized user can refresh public iframe compatibility', function () {
    [, , $canvas, $owner] = createVisibleCanvas();

    Http::fake([
        'https://example.com/' => Http::response('<html>not stored</html>', 200),
    ]);

    $this
        ->actingAs($owner)
        ->from(route('canvases.review', $canvas->public_id))
        ->post(route('canvases.review.public-iframe.refresh', $canvas->public_id))
        ->assertRedirect(route('canvases.review', $canvas->public_id))
        ->assertSessionHas('status', 'public-iframe-refreshed');

    $iframe = $canvas->refresh()->settings['review_surface']['iframe'];

    expect($iframe['state'])->toBe('candidate')
        ->and($iframe['canAttempt'])->toBeTrue()
        ->and($iframe['scope'])->toBe('public_url')
        ->and($iframe['checkedUrl'])->toBe('https://example.com/');
});

test('public iframe candidate is exposed as renderable review iframe source', function () {
    [, , $canvas, $owner] = createVisibleCanvas();
    $canvas->forceFill([
        'settings' => [
            'review_surface' => [
                'iframe' => [
                    'state' => 'candidate',
                    'canAttempt' => true,
                    'reason' => 'headers_allow_direct_iframe_candidate',
                    'safeMessage' => 'Headers allow iframe preview.',
                    'checkedAt' => now()->toISOString(),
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
            ->where('canvas.review.capabilities.refreshPublicIframe', true)
        );
});

test('public iframe refresh records blocked target headers without rendering source', function () {
    [, , $canvas, $owner] = createVisibleCanvas();

    Http::fake([
        'https://example.com/' => Http::response('', 200, ['X-Frame-Options' => 'DENY']),
    ]);

    $this
        ->actingAs($owner)
        ->post(route('canvases.review.public-iframe.refresh', $canvas->public_id))
        ->assertRedirect();

    $iframe = $canvas->refresh()->settings['review_surface']['iframe'];

    expect($iframe['state'])->toBe('blocked')
        ->and($iframe['canAttempt'])->toBeFalse()
        ->and($iframe['reason'])->toBe('x_frame_options_deny');
});

test('reviewer and outsider cannot refresh public iframe compatibility', function () {
    [, , $canvas, $reviewer] = createVisibleCanvas(WorkspaceMember::ROLE_REVIEWER);
    $outsider = User::factory()->create();

    $this
        ->actingAs($reviewer)
        ->post(route('canvases.review.public-iframe.refresh', $canvas->public_id))
        ->assertForbidden();

    $this
        ->actingAs($outsider)
        ->post(route('canvases.review.public-iframe.refresh', $canvas->public_id))
        ->assertForbidden();
});
