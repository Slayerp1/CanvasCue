<?php

use App\Domain\Canvases\Services\TargetHttpClient;
use App\Domain\Canvases\Services\WebsiteUrlSafety;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config(['canvascue.proxy.domain' => null]);
});

function bindProxyTargetClient(array $ips = ['example.com' => ['93.184.216.34']]): void
{
    app()->instance(TargetHttpClient::class, new TargetHttpClient(new WebsiteUrlSafety(fn (string $host): array => $ips[$host] ?? [])));
}

test('authorized user can load controlled proxy preview html', function () {
    [, , $canvas, , $owner] = createCommentableCanvas();
    bindProxyTargetClient();

    Http::fake([
        'https://example.com/' => Http::response('<!doctype html><html><head><title>Example</title></head><body><img src="hero image.jpg"><h1>Hello</h1></body></html>', 200, [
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
        ->assertSee("type === 'scroll:by'", false)
        ->assertSee('/_proxy/resource?', false)
        ->assertSee(rawurlencode('https://example.com/hero%20image.jpg'), false)
        ->assertSee('signature=', false)
        ->assertSee('<h1>Hello</h1>', false)
        // Opened directly in a tab, the target's scripts still get an opaque origin (no app session).
        ->assertHeader('Content-Security-Policy', "default-src * data: blob: 'unsafe-inline' 'unsafe-eval'; frame-ancestors 'self'; sandbox allow-scripts allow-forms allow-popups;");
});

test('review state exposes proxy source after direct iframe is blocked', function () {
    [, , $canvas, , $owner] = createCommentableCanvas();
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

test('review state exposes proxy source for comment mode when direct iframe is available', function () {
    [, , $canvas, , $owner] = createCommentableCanvas();
    $canvas->forceFill([
        'settings' => [
            'review_surface' => [
                'iframe' => [
                    'state' => 'candidate',
                    'canAttempt' => true,
                    'reason' => 'headers_allow_direct_iframe_candidate',
                    'safeMessage' => 'No iframe-blocking response headers were detected.',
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
            ->where('canvas.review.target.iframe.src', 'https://example.com/')
            ->where('canvas.review.target.proxy.state', 'available')
            ->where('canvas.review.target.proxy.canAttempt', true)
            ->where('canvas.review.target.proxy.src', route('canvases.review.proxy', $canvas->public_id))
        );
});

test('proxy preview rejects non html responses', function () {
    [, , $canvas, , $owner] = createCommentableCanvas();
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
    [, , $canvas, , $owner] = createCommentableCanvas();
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
    [, , $canvas] = createCommentableCanvas();
    $outsider = createOutsider();

    $this
        ->actingAs($outsider)
        ->get(route('canvases.review.proxy', $canvas->public_id))
        ->assertForbidden();
});

test('proxy preview presents the original page path to site scripts before they run', function () {
    [, , $canvas, , $owner] = createCommentableCanvas();
    $canvas->forceFill([
        'source_url' => 'https://example.com/@author/post-slug?ref=feed',
        'normalized_url' => 'https://example.com/@author/post-slug?ref=feed',
    ])->save();
    bindProxyTargetClient();

    Http::fake([
        'https://example.com/*' => Http::response('<!doctype html><html><head><script src="app.js"></script></head><body>Post</body></html>', 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
        ]),
    ]);

    $html = $this
        ->actingAs($owner)
        ->get(route('canvases.review.proxy', $canvas->public_id))
        ->assertOk()
        ->getContent();

    $replaceState = "history.replaceState(history.state,'',\"/@author/post-slug?ref=feed\")";
    expect($html)->toContain($replaceState)
        // The location fix must run before the site's own scripts.
        ->and(strpos($html, $replaceState))->toBeLessThan(strpos($html, '/_proxy/resource?'));
});

test('the injected original path cannot break out of its script tag', function () {
    [, , $canvas, , $owner] = createCommentableCanvas();
    $canvas->forceFill([
        'source_url' => 'https://example.com/a%3C/script%3E%3Cscript%3Ealert(1)',
        'normalized_url' => 'https://example.com/a</script><script>alert(1)',
    ])->save();
    bindProxyTargetClient();

    Http::fake([
        'https://example.com/*' => Http::response('<!doctype html><html><head></head><body>Ok</body></html>', 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
        ]),
    ]);

    $html = $this->actingAs($owner)->get(route('canvases.review.proxy', $canvas->public_id))->getContent();

    expect($html)->not->toContain('<script>alert(1)');
});
