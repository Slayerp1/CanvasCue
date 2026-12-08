<?php

use App\Domain\Canvases\Services\TargetHttpClient;
use App\Domain\Canvases\Services\UnsafeWebsiteUrlException;
use App\Domain\Canvases\Services\WebsiteUrlSafety;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

function targetClientWithIps(array $ips): TargetHttpClient
{
    return new TargetHttpClient(new WebsiteUrlSafety(fn (string $host): array => $ips[$host] ?? []));
}

test('it fetches a safe target without following redirects automatically', function () {
    Http::fake([
        'https://example.com/' => Http::response('ok', 200),
    ]);

    $result = targetClientWithIps(['example.com' => ['93.184.216.34']])->fetch('https://example.com');

    expect($result->status)->toBe(200)
        ->and($result->body)->toBe('ok')
        ->and($result->finalUrl->normalized)->toBe('https://example.com/')
        ->and($result->visitedUrls)->toBe(['https://example.com/']);

    Http::assertSent(fn (Request $request) => $request->url() === 'https://example.com/');
});

test('it revalidates each absolute redirect before fetching it', function () {
    Http::fake([
        'https://example.com/' => Http::response('', 302, ['Location' => 'https://www.example.com/final']),
        'https://www.example.com/final' => Http::response('final', 200),
    ]);

    $result = targetClientWithIps([
        'example.com' => ['93.184.216.34'],
        'www.example.com' => ['93.184.216.34'],
    ])->fetch('https://example.com');

    expect($result->status)->toBe(200)
        ->and($result->body)->toBe('final')
        ->and($result->finalUrl->normalized)->toBe('https://www.example.com/final')
        ->and($result->visitedUrls)->toBe([
            'https://example.com/',
            'https://www.example.com/final',
        ]);
});

test('it resolves and revalidates relative redirects', function () {
    Http::fake([
        'https://example.com/path/start' => Http::response('', 302, ['Location' => '/next']),
        'https://example.com/next' => Http::response('next', 200),
    ]);

    $result = targetClientWithIps(['example.com' => ['93.184.216.34']])->fetch('https://example.com/path/start');

    expect($result->finalUrl->normalized)->toBe('https://example.com/next')
        ->and($result->body)->toBe('next');
});

test('it blocks redirects to private or reserved destinations before fetching them', function () {
    Http::fake([
        'https://example.com/' => Http::response('', 302, ['Location' => 'http://169.254.169.254/latest/meta-data']),
        'http://169.254.169.254/*' => Http::response('blocked target should not be fetched', 200),
    ]);

    targetClientWithIps(['example.com' => ['93.184.216.34']])->fetch('https://example.com');
})->throws(UnsafeWebsiteUrlException::class, 'blocked_ip_range');

test('it blocks redirects to hostnames resolving to private ranges before fetching them', function () {
    Http::fake([
        'https://example.com/' => Http::response('', 302, ['Location' => 'https://internal.test']),
        'https://internal.test/*' => Http::response('blocked target should not be fetched', 200),
    ]);

    targetClientWithIps([
        'example.com' => ['93.184.216.34'],
        'internal.test' => ['10.0.0.5'],
    ])->fetch('https://example.com');
})->throws(UnsafeWebsiteUrlException::class, 'blocked_ip_range');

test('it stops redirect loops', function () {
    Http::fake([
        'https://example.com/*' => Http::response('', 302, ['Location' => 'https://example.com/loop']),
    ]);

    (new TargetHttpClient(new WebsiteUrlSafety(fn (string $host): array => ['93.184.216.34']), maxRedirects: 2))
        ->fetch('https://example.com');
})->throws(UnsafeWebsiteUrlException::class, 'too_many_redirects');

test('it probes safe target headers without returning response body', function () {
    Http::fake([
        'https://example.com/' => Http::response('body must not be exposed by probe', 200, [
            'X-Frame-Options' => 'DENY',
        ]),
    ]);

    $result = targetClientWithIps(['example.com' => ['93.184.216.34']])->probeHeaders('https://example.com');

    expect($result->status)->toBe(200)
        ->and($result->finalUrl->normalized)->toBe('https://example.com/')
        ->and($result->headers['X-Frame-Options'][0])->toBe('DENY')
        ->and($result->visitedUrls)->toBe(['https://example.com/']);
});

test('it revalidates redirects while probing headers', function () {
    Http::fake([
        'https://example.com/' => Http::response('', 302, ['Location' => 'https://www.example.com/final']),
        'https://www.example.com/final' => Http::response('', 200, ['Content-Security-Policy' => "frame-ancestors 'none'"]),
    ]);

    $result = targetClientWithIps([
        'example.com' => ['93.184.216.34'],
        'www.example.com' => ['93.184.216.34'],
    ])->probeHeaders('https://example.com');

    expect($result->finalUrl->normalized)->toBe('https://www.example.com/final')
        ->and($result->headers['Content-Security-Policy'][0])->toBe("frame-ancestors 'none'");
});

test('it probes local fixture headers through explicit fixture gate', function () {
    Http::fake([
        'http://127.0.0.1:8787/static-frame-allowed' => Http::response('', 200),
    ]);

    $result = targetClientWithIps([])->probeLocalFixtureHeaders('http://127.0.0.1:8787/static-frame-allowed');

    expect($result->status)->toBe(200)
        ->and($result->finalUrl->normalized)->toBe('http://127.0.0.1:8787/static-frame-allowed');
});

test('local fixture header probe rejects redirects outside fixture ports', function () {
    Http::fake([
        'http://127.0.0.1:8787/start' => Http::response('', 302, ['Location' => 'http://127.0.0.1:8000/dashboard']),
        'http://127.0.0.1:8000/*' => Http::response('must not fetch', 200),
    ]);

    targetClientWithIps([])->probeLocalFixtureHeaders('http://127.0.0.1:8787/start');
})->throws(UnsafeWebsiteUrlException::class, 'local_fixture_required');

test('it blocks redirects to internal targets without fetching them', function (string $location, string $reason) {
    Http::fake([
        'https://example.com/' => Http::response('', 302, ['Location' => $location]),
        '*' => Http::response('blocked target should not be fetched', 200),
    ]);

    expect(fn () => targetClientWithIps(['example.com' => ['93.184.216.34']])->fetch('https://example.com'))
        ->toThrow(UnsafeWebsiteUrlException::class, $reason);

    Http::assertSentCount(1);
})->with([
    'ipv6 loopback' => ['http://[::1]/admin', 'blocked_ip_range'],
    'ipv6 link-local' => ['http://[fe80::1]/', 'blocked_ip_range'],
    'protocol-relative private host' => ['//10.0.0.1/internal', 'blocked_ip_range'],
    'ipv4-mapped metadata' => ['http://[::ffff:169.254.169.254]/latest/meta-data', 'blocked_ip_range'],
    'file scheme' => ['file:///etc/passwd', 'invalid_url'],
    'gopher scheme' => ['gopher://example.com/_GET', 'unsupported_scheme'],
]);

test('it blocks header probe redirects to internal targets without probing them', function () {
    Http::fake([
        'https://example.com/' => Http::response('', 302, ['Location' => 'http://169.254.169.254/latest/meta-data']),
        '*' => Http::response('blocked target should not be probed', 200),
    ]);

    expect(fn () => targetClientWithIps(['example.com' => ['93.184.216.34']])->probeHeaders('https://example.com'))
        ->toThrow(UnsafeWebsiteUrlException::class, 'blocked_ip_range');

    Http::assertSentCount(1);
});
