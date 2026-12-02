<?php

use App\Domain\Analytics\Enums\ProductAnalyticsEventName;
use App\Domain\Canvases\Actions\StoreDirectIframeCompatibility;
use App\Domain\Canvases\Services\UnsafeWebsiteUrlException;
use App\Models\ProductAnalyticsEvent;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

beforeEach(fn () => config()->set('canvascue.analytics.enabled', true));

function refreshCompatibility($test, $canvas, $owner): void
{
    $test->actingAs($owner)
        ->from(route('canvases.review', $canvas->public_id))
        ->post(route('canvases.review.public-iframe.refresh', $canvas->public_id));
}

test('a compatibility check records only its outcome, never the address', function () {
    [, , $canvas, $owner] = createVisibleCanvas();
    Http::fake(['https://example.com/' => Http::response('<html>secret page body</html>', 200)]);

    refreshCompatibility($this, $canvas, $owner);

    // toEqual: MySQL stores JSON keys in its own order, so compare contents, not key order.
    $event = ProductAnalyticsEvent::query()->sole();
    expect($event->event_name)->toBe(ProductAnalyticsEventName::ReviewCompatibilityChecked->value)
        ->and($event->properties)->toEqual([
            'state' => 'candidate',
            'reason' => 'headers_allow_direct_iframe_candidate',
            'scope' => 'public_url',
        ])
        ->and(json_encode($event->getAttributes()))->not->toContain('example.com')
        ->and(json_encode($event->getAttributes()))->not->toContain('secret page body');
});

test('blocked sites record the reason code', function (array $headers, string $reason) {
    [, , $canvas, $owner] = createVisibleCanvas();
    Http::fake(['https://example.com/' => Http::response('<html></html>', 200, $headers)]);

    refreshCompatibility($this, $canvas, $owner);

    expect(ProductAnalyticsEvent::query()->sole()->properties)->toEqual(['state' => 'blocked', 'reason' => $reason, 'scope' => 'public_url']);
})->with([
    'x-frame-options deny' => [['X-Frame-Options' => 'DENY'], 'x_frame_options_deny'],
    'x-frame-options sameorigin' => [['X-Frame-Options' => 'SAMEORIGIN'], 'x_frame_options_sameorigin'],
    'csp frame-ancestors' => [['Content-Security-Policy' => "frame-ancestors 'none'"], 'csp_frame_ancestors'],
]);

test('an unreachable site records probe_failed and the error still reaches the caller', function () {
    [, , $canvas, $owner] = createVisibleCanvas();
    Http::fake(fn () => throw new ConnectionException('connection refused to internal-host'));

    expect(fn () => app(StoreDirectIframeCompatibility::class)->handle($canvas, 'http://localhost', actor: $owner))
        ->toThrow(ConnectionException::class);

    $event = ProductAnalyticsEvent::query()->sole();
    expect($event->properties)->toEqual(['state' => 'unreachable', 'reason' => 'probe_failed', 'scope' => 'public_url'])
        ->and(json_encode($event->getAttributes()))->not->toContain('internal-host');
});

test('an unsafe address records unsafe_url', function () {
    [, , $canvas, $owner] = createVisibleCanvas();
    $canvas->forceFill(['normalized_url' => 'http://169.254.169.254/latest/meta-data/'])->save();

    expect(fn () => app(StoreDirectIframeCompatibility::class)->handle($canvas, 'http://localhost', actor: $owner))
        ->toThrow(UnsafeWebsiteUrlException::class);

    expect(ProductAnalyticsEvent::query()->sole()->properties)->toEqual(['state' => 'unreachable', 'reason' => 'unsafe_url', 'scope' => 'public_url']);
});

test('nothing is recorded when analytics are off, the workspace opted out, or there is no member', function () {
    [$workspace, , $canvas, $owner] = createVisibleCanvas();
    Http::fake(['https://example.com/' => Http::response('<html></html>', 200)]);

    config()->set('canvascue.analytics.enabled', false);
    refreshCompatibility($this, $canvas, $owner);

    config()->set('canvascue.analytics.enabled', true);
    $workspace->forceFill(['settings' => ['privacy' => ['product_analytics_enabled' => false]]])->save();
    refreshCompatibility($this, $canvas, $owner);

    $workspace->forceFill(['settings' => []])->save();
    app(StoreDirectIframeCompatibility::class)->handle($canvas->refresh(), 'http://localhost');

    expect(ProductAnalyticsEvent::query()->count())->toBe(0);
});
