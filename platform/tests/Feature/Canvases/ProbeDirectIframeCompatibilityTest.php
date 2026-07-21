<?php

use App\Domain\Canvases\Actions\ProbeDirectIframeCompatibility;
use App\Domain\Canvases\Services\TargetHttpClient;
use App\Domain\Canvases\Services\UnsafeWebsiteUrlException;
use App\Domain\Canvases\Services\WebsiteUrlSafety;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

function iframeProbeWithIps(array $ips): ProbeDirectIframeCompatibility
{
    app()->instance(TargetHttpClient::class, new TargetHttpClient(new WebsiteUrlSafety(fn (string $host): array => $ips[$host] ?? [])));

    return app(ProbeDirectIframeCompatibility::class);
}

test('safe iframe probe marks fixture style allowed headers as candidate', function () {
    Http::fake([
        'https://fixture.example/static-frame-allowed' => Http::response('<html>body not stored</html>', 200),
    ]);

    $result = iframeProbeWithIps(['fixture.example' => ['93.184.216.34']])->handle(
        targetUrl: 'https://fixture.example/static-frame-allowed',
        appOrigin: 'http://127.0.0.1:8000',
    );

    expect($result->state)->toBe('candidate')
        ->and($result->canAttempt)->toBeTrue();

    Http::assertSent(fn (Request $request) => $request->url() === 'https://fixture.example/static-frame-allowed');
});

test('safe iframe probe blocks x frame deny headers', function () {
    Http::fake([
        'https://fixture.example/x-frame-deny' => Http::response('', 200, ['X-Frame-Options' => 'DENY']),
    ]);

    $result = iframeProbeWithIps(['fixture.example' => ['93.184.216.34']])->handle(
        targetUrl: 'https://fixture.example/x-frame-deny',
        appOrigin: 'http://127.0.0.1:8000',
    );

    expect($result->state)->toBe('blocked')
        ->and($result->reason)->toBe('x_frame_options_deny');
});

test('safe iframe probe blocks csp frame ancestor headers after redirect revalidation', function () {
    Http::fake([
        'https://fixture.example/redirect-chain' => Http::response('', 302, ['Location' => 'https://fixture.example/csp-frame-deny']),
        'https://fixture.example/csp-frame-deny' => Http::response('', 200, ['Content-Security-Policy' => "frame-ancestors 'none'"]),
    ]);

    $result = iframeProbeWithIps(['fixture.example' => ['93.184.216.34']])->handle(
        targetUrl: 'https://fixture.example/redirect-chain',
        appOrigin: 'http://127.0.0.1:8000',
    );

    expect($result->state)->toBe('blocked')
        ->and($result->reason)->toBe('csp_frame_ancestors');
});

test('safe iframe probe blocks unsafe redirect destinations', function () {
    Http::fake([
        'https://fixture.example/redirect-private' => Http::response('', 302, ['Location' => 'http://169.254.169.254/latest/meta-data']),
        'http://169.254.169.254/*' => Http::response('must not fetch', 200),
    ]);

    iframeProbeWithIps(['fixture.example' => ['93.184.216.34']])->handle(
        targetUrl: 'https://fixture.example/redirect-private',
        appOrigin: 'http://127.0.0.1:8000',
    );
})->throws(UnsafeWebsiteUrlException::class, 'blocked_ip_range');
