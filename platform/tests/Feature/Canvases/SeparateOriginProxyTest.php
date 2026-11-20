<?php

use App\Domain\Canvases\Services\ReviewProxyOrigin;
use App\Domain\Canvases\Services\ReviewProxySite;
use App\Domain\Canvases\Services\TargetHttpClient;
use App\Domain\Canvases\Services\WebsiteUrlSafety;
use App\Models\Canvas;
use App\Models\CanvasShareLink;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

/** Resolve hosts to fixed IPs so tests never touch real DNS. */
function fakeProxyDns(array $ips = ['example.com' => ['93.184.216.34']]): void
{
    app()->instance(TargetHttpClient::class, new TargetHttpClient(new WebsiteUrlSafety(fn (string $host): array => $ips[$host] ?? [])));
}

function proxyCanvas(string $url = 'https://example.com/blog/post?ref=feed'): array
{
    [$workspace, , $canvas, $member, $owner] = createCommentableCanvas();
    $canvas->forceFill(['source_url' => $url, 'normalized_url' => $url, 'status' => Canvas::STATUS_ACTIVE])->save();

    return [$canvas->refresh(), $member, $owner, $workspace];
}

function proxyHostFor(Canvas $canvas, string $kind = ReviewProxyOrigin::KIND_MEMBER): string
{
    return app(ReviewProxyOrigin::class)->hostLabel($canvas, $kind).'.proxy.test';
}

test('members get a separate-origin proxy URL that mirrors the real page path', function () {
    [$canvas, $member] = proxyCanvas();

    $this->actingAs($member)
        ->get(route('canvases.review', $canvas->public_id))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('canvas.review.target.proxy.preferred', true)
            ->where('canvas.review.target.proxy.src', fn (string $src) => str_starts_with($src, 'http://'.strtolower($canvas->public_id).'-m')
                && str_ends_with($src, '.proxy.test/blog/post?ref=feed'))
            ->where('canvas.review.target.proxy.origin', fn (string $origin) => ! str_contains($origin, '/blog'))
            ->where('canvas.review.target.proxy.sandbox', ['allow-scripts', 'allow-same-origin', 'allow-forms', 'allow-popups']));
});

test('share-link guests get a guest-kind proxy URL', function () {
    [$canvas, , $owner] = proxyCanvas();
    $canvas->forceFill(['guest_access_mode' => Canvas::GUEST_ACCESS_LINK])->save();
    CanvasShareLink::query()->create(['canvas_id' => $canvas->id, 'token_hash' => hash('sha256', 'proxy-guest-token'), 'created_by_user_id' => $owner->id]);

    $this->get('/guest/c/proxy-guest-token')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('canvas.review.target.proxy.preferred', true)
            ->where('canvas.review.target.proxy.src', fn (string $src) => str_contains($src, strtolower($canvas->public_id).'-g')));
});

test('the proxy origin serves the mirrored target path with the bridge and safe headers', function () {
    [$canvas] = proxyCanvas();
    fakeProxyDns();
    Http::fake([
        'https://example.com/blog/post?ref=feed' => Http::response(
            '<!doctype html><html><head><title>Post</title></head><body><a href="https://example.com/about">About</a><a href="https://example.com">Home</a><a href="https://example.com.evil.test/x">Evil</a><script>var api="https:\/\/example.com\/api";</script></body></html>',
            200,
            [
                'Content-Type' => 'text/html; charset=UTF-8',
                'Set-Cookie' => 'upstream=secret; Path=/',
                'Content-Security-Policy' => "frame-ancestors 'none'",
                'X-Frame-Options' => 'DENY',
            ],
        ),
    ]);

    $response = $this->get('http://'.proxyHostFor($canvas).'/blog/post?ref=feed');

    $response->assertOk()
        ->assertHeader('Content-Security-Policy', 'frame-ancestors http://localhost')
        ->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeaderMissing('Set-Cookie')
        ->assertHeaderMissing('X-Frame-Options')
        ->assertSee('canvascue.target-bridge', false)
        ->assertSee('<a href="/about">', false)
        ->assertSee('<a href="/">Home', false)
        ->assertSee('https://example.com.evil.test/x', false)
        ->assertSee('var api="\/api"', false);

    // No session or app cookies are ever issued on the proxy origin.
    expect($response->headers->getCookies())->toBe([]);

    Http::assertSent(fn (ClientRequest $request) => $request->url() === 'https://example.com/blog/post?ref=feed'
        && ! $request->hasHeader('Cookie')
        && ! $request->hasHeader('Authorization'));
});

test('non-html resources pass through without frame policy', function () {
    [$canvas] = proxyCanvas();
    fakeProxyDns();
    Http::fake(['https://example.com/logo.png' => Http::response('PNGDATA', 200, ['Content-Type' => 'image/png'])]);

    $this->get('http://'.proxyHostFor($canvas).'/logo.png')
        ->assertOk()
        ->assertHeader('Content-Type', 'image/png')
        ->assertHeaderMissing('Content-Security-Policy');
});

test('same-origin redirects are reflected to the frame as relative redirects', function () {
    [$canvas] = proxyCanvas();
    fakeProxyDns();
    Http::fake([
        'https://example.com/about' => Http::response('', 301, ['Location' => 'https://example.com/about/']),
        'https://example.com/about/' => Http::response('<html><head></head><body>About</body></html>', 200, ['Content-Type' => 'text/html']),
    ]);

    $this->get('http://'.proxyHostFor($canvas).'/about')
        ->assertStatus(302)
        ->assertHeader('Location', '/about/');
});

test('tampered, foreign and malformed proxy hosts are rejected without fetching', function () {
    [$canvas] = proxyCanvas();
    [$otherCanvas] = proxyCanvas();
    Http::fake();

    $label = app(ReviewProxyOrigin::class)->hostLabel($canvas, ReviewProxyOrigin::KIND_MEMBER);
    // Same signature, different canvas id: must fail.
    $forged = strtolower($otherCanvas->public_id).substr($label, 26);
    // Flip the last signature character.
    $tampered = substr($label, 0, -1).(substr($label, -1) === '0' ? '1' : '0');

    foreach ([$forged, $tampered, 'not-a-pass', strtolower($canvas->public_id)] as $host) {
        $this->get('http://'.$host.'.proxy.test/')->assertNotFound();
    }

    Http::assertNothingSent();
});

test('expired proxy passes are rejected', function () {
    [$canvas] = proxyCanvas();
    Http::fake();
    $host = proxyHostFor($canvas);

    Carbon::setTestNow(now()->addHours(5));

    $this->get('http://'.$host.'/')->assertNotFound()->assertSee('expired');
    Http::assertNothingSent();

    Carbon::setTestNow();
});

test('the proxy refuses form submissions and other writes', function () {
    [$canvas] = proxyCanvas();
    Http::fake();

    foreach (['post', 'put', 'patch', 'delete'] as $method) {
        $this->{$method}('http://'.proxyHostFor($canvas).'/login', ['user' => 'x'])->assertStatus(405);
    }

    Http::assertNothingSent();
});

test('guest passes stop working when guest access is turned off', function () {
    [$canvas] = proxyCanvas();
    $canvas->forceFill(['guest_access_mode' => Canvas::GUEST_ACCESS_DISABLED])->save();
    Http::fake();

    $this->get('http://'.proxyHostFor($canvas, ReviewProxyOrigin::KIND_GUEST).'/')->assertNotFound();
    Http::assertNothingSent();
});

test('the proxy never fetches private or internal addresses', function () {
    [$canvas] = proxyCanvas('https://internal.example/admin');
    fakeProxyDns(['internal.example' => ['10.0.0.5']]);
    Http::fake();

    $this->get('http://'.proxyHostFor($canvas).'/admin')->assertForbidden();
    Http::assertNothingSent();
});

test('redirects into private networks are blocked mid-chain', function () {
    [$canvas] = proxyCanvas();
    fakeProxyDns(['example.com' => ['93.184.216.34'], 'metadata.internal' => ['169.254.169.254']]);
    Http::fake([
        'https://example.com/go' => Http::response('', 302, ['Location' => 'http://metadata.internal/latest/meta-data']),
        '*' => Http::response('should not be fetched', 200),
    ]);

    $this->get('http://'.proxyHostFor($canvas).'/go')->assertForbidden();
    Http::assertNotSent(fn (ClientRequest $request) => str_contains($request->url(), 'metadata.internal'));
});

test('origin relativizing only touches the exact target hosts', function () {
    $site = app(ReviewProxySite::class);

    $out = $site->relativizeOrigins(
        'a https://example.com/x b //example.com/y c https://example.com" d https://example.com.evil.test/z e https://notexample.com/w f https:\/\/example.com\/v',
        ['https://example.com'],
    );

    expect($out)->toBe('a /x b /y c /" d https://example.com.evil.test/z e https://notexample.com/w f \/v');
});

test('proxy routes do not exist on the application host', function () {
    [$canvas, $member] = proxyCanvas();

    // The app host keeps serving the app, not proxied content.
    $this->actingAs($member)->get('/blog/post')->assertNotFound();
});

test('html fragments fetched by the site are not given the bridge; page documents are', function () {
    [$canvas] = proxyCanvas('https://example.com/');
    fakeProxyDns();
    Http::fake([
        'https://example.com/nav.plain.html' => Http::response('<div><picture><img src="./logo.png"></picture></div><div><ul><li>Menu</li></ul></div>', 200, ['Content-Type' => 'text/html']),
        'https://example.com/' => Http::response('<!doctype html><html><head></head><body>Home</body></html>', 200, ['Content-Type' => 'text/html']),
    ]);
    $host = 'http://'.proxyHostFor($canvas);

    // fetch('/nav.plain.html') from the page: Sec-Fetch-Dest is "empty".
    $fragment = $this->withHeader('Sec-Fetch-Dest', 'empty')->get($host.'/nav.plain.html')->assertOk();
    expect($fragment->getContent())->toStartWith('<div><picture>')->not->toContain('canvascue.target-bridge');

    // Without Sec-Fetch-Dest, markup without a document structure is still treated as a fragment.
    $this->withHeaders(['Sec-Fetch-Dest' => ''])->get($host.'/nav.plain.html')->assertDontSee('canvascue.target-bridge', false);

    $this->withHeader('Sec-Fetch-Dest', 'iframe')->get($host.'/')->assertSee('canvascue.target-bridge', false);
});

test('video and audio are loaded straight from the canvas site, never fetched by CanvasCue', function () {
    [$canvas] = proxyCanvas('https://example.com/');
    fakeProxyDns();
    Http::fake();
    $host = 'http://'.proxyHostFor($canvas);

    $this->withHeader('Sec-Fetch-Dest', 'video')->get($host.'/media/banner.mp4?v=2')
        ->assertRedirect('https://example.com/media/banner.mp4?v=2')
        ->assertHeader('Referrer-Policy', 'no-referrer');
    $this->get($host.'/audio/intro.MP3')->assertRedirect('https://example.com/audio/intro.MP3');

    // An image that happens to end in .mp4 elsewhere is not the concern: a non-media destination is proxied.
    Http::fake(['https://example.com/poster.mp4' => Http::response('IMG', 200, ['Content-Type' => 'image/png'])]);
    $this->withHeader('Sec-Fetch-Dest', 'image')->get($host.'/poster.mp4')->assertOk();

    Http::assertSentCount(1);
});
