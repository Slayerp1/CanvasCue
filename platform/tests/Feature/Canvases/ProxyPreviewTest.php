<?php

use App\Domain\Canvases\Services\TargetHttpClient;
use App\Domain\Canvases\Services\WebsiteUrlSafety;
use App\Models\User;
use Illuminate\Support\Facades\Http;

function bindProxyTargetClient(array $ips = ['example.com' => ['93.184.216.34']]): void
{
    app()->instance(TargetHttpClient::class, new TargetHttpClient(new WebsiteUrlSafety(fn (string $host): array => $ips[$host] ?? [])));
}

test('authorized user can load controlled proxy preview html', function () {
    [, , $canvas, $owner] = createVisibleCanvas();
    bindProxyTargetClient();

    Http::fake([
        'https://example.com/' => Http::response('<!doctype html><html><head><title>Example</title></head><body><img src="hero.jpg"><h1>Hello</h1></body></html>', 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
        ]),
    ]);

    $this
        ->actingAs($owner)
        ->get(route('canvases.review.proxy', $canvas->public_id))
        ->assertOk()
        ->assertHeader('Content-Type', 'text/html; charset=UTF-8')
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertSee('<base href="https://example.com/">', false)
        ->assertSee('canvascue.target-bridge', false)
        ->assertSee(route('proxy.resource', ['url' => 'https://example.com/hero.jpg']), false)
        ->assertSee('<h1>Hello</h1>', false);
});

test('review state exposes proxy source after direct iframe is blocked', function () {
    [, , $canvas, $owner] = createVisibleCanvas();
    $canvas->forceFill([
        'settings' => [
            'review_surface' => [
                'iframe' => [
                    'state' => 'blocked',
                    'canAttempt' => false,
                    'reason' => 'x_frame_options_sameorigin',
                    'safeMessage' => 'The target page only allows iframe embedding from its own origin.',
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
        ->assertInertia(fn ($page) => $page
            ->where('canvas.review.target.iframe.src', null)
            ->where('canvas.review.target.proxy.state', 'available')
            ->where('canvas.review.target.proxy.canAttempt', true)
            ->where('canvas.review.target.proxy.src', route('canvases.review.proxy', $canvas->public_id))
        );
});

test('proxy preview rejects non html responses', function () {
    [, , $canvas, $owner] = createVisibleCanvas();
    bindProxyTargetClient();

    Http::fake([
        'https://example.com/' => Http::response('{"ok":true}', 200, [
            'Content-Type' => 'application/json',
        ]),
    ]);

    $this
        ->actingAs($owner)
        ->get(route('canvases.review.proxy', $canvas->public_id))
        ->assertStatus(422)
        ->assertSee('Target did not return an HTML document for proxy preview.');
});

test('proxy preview blocks unsafe redirects before fetching destination', function () {
    [, , $canvas, $owner] = createVisibleCanvas();
    bindProxyTargetClient(['example.com' => ['93.184.216.34']]);

    Http::fake([
        'https://example.com/' => Http::response('', 302, ['Location' => 'http://169.254.169.254/latest/meta-data']),
        'http://169.254.169.254/*' => Http::response('must not fetch', 200),
    ]);

    $this
        ->actingAs($owner)
        ->get(route('canvases.review.proxy', $canvas->public_id))
        ->assertStatus(422)
        ->assertSee('CanvasCue blocked this target during safe proxy validation.');
});

test('outsider cannot load proxy preview for another workspace canvas', function () {
    [, , $canvas] = createVisibleCanvas();
    $outsider = User::factory()->create();

    $this
        ->actingAs($outsider)
        ->get(route('canvases.review.proxy', $canvas->public_id))
        ->assertForbidden();
});
