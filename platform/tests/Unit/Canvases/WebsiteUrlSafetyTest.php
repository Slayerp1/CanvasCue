<?php

use App\Domain\Canvases\Services\UnsafeWebsiteUrlException;
use App\Domain\Canvases\Services\WebsiteUrlSafety;

function safetyWithIps(array $ips): WebsiteUrlSafety
{
    return new WebsiteUrlSafety(fn (string $host): array => $ips[$host] ?? []);
}

test('it normalizes public http and https urls', function () {
    $safety = safetyWithIps([
        'example.com' => ['93.184.216.34'],
    ]);

    expect($safety->validate(' HTTPS://Example.com ')->normalized)->toBe('https://example.com/')
        ->and($safety->validate('http://example.com/path?a=1')->normalized)->toBe('http://example.com/path?a=1');
});

test('it rejects empty malformed and unsupported scheme urls', function (string $url, string $reason) {
    safetyWithIps([])->validate($url);
})->throws(UnsafeWebsiteUrlException::class)->with([
    ['', 'empty_url'],
    ['not-a-url', 'invalid_url'],
    ['ftp://example.com', 'unsupported_scheme'],
]);

test('it rejects embedded credentials and unsupported ports', function (string $url) {
    safetyWithIps(['example.com' => ['93.184.216.34']])->validate($url);
})->throws(UnsafeWebsiteUrlException::class)->with([
    ['https://user:pass@example.com'],
    ['https://example.com:8443'],
]);

test('it rejects unresolved hosts', function () {
    safetyWithIps(['example.com' => []])->validate('https://example.com');
})->throws(UnsafeWebsiteUrlException::class, 'host_not_resolved');

test('it rejects direct private and reserved ip hosts', function (string $url) {
    safetyWithIps([])->validate($url);
})->throws(UnsafeWebsiteUrlException::class, 'blocked_ip_range')->with([
    ['http://127.0.0.1'],
    ['http://10.0.0.5'],
    ['http://172.16.0.1'],
    ['http://192.168.1.1'],
    ['http://169.254.169.254'],
    ['http://0.0.0.0'],
    ['http://[::1]'],
]);

test('it rejects hostnames that resolve to private or reserved ranges', function (array $ips) {
    safetyWithIps(['internal.test' => $ips])->validate('https://internal.test');
})->throws(UnsafeWebsiteUrlException::class, 'blocked_ip_range')->with([
    [['127.0.0.1']],
    [['10.10.10.10']],
    [['169.254.169.254']],
    [['::1']],
    [['93.184.216.34', '10.0.0.5']],
]);

test('it accepts public ipv4 and ipv6 resolutions', function () {
    $safety = safetyWithIps([
        'example.com' => ['93.184.216.34', '2606:2800:220:1:248:1893:25c8:1946'],
    ]);

    $result = $safety->validate('https://example.com/docs');

    expect($result->host)->toBe('example.com')
        ->and($result->resolvedIps)->toBe(['93.184.216.34', '2606:2800:220:1:248:1893:25c8:1946']);
});

test('it allows only explicit local review fixture urls through fixture validator', function () {
    $safety = safetyWithIps([]);

    expect($safety->validateLocalFixture('http://127.0.0.1:8787/static-frame-allowed')->normalized)
        ->toBe('http://127.0.0.1:8787/static-frame-allowed')
        ->and($safety->validateLocalFixture('http://localhost:8788/x-frame-deny')->normalized)
        ->toBe('http://localhost:8788/x-frame-deny');
});

test('fixture validator rejects non fixture loopback and public urls', function (string $url, string $reason) {
    safetyWithIps([])->validateLocalFixture($url);
})->throws(UnsafeWebsiteUrlException::class)->with([
    ['https://127.0.0.1:8787/static-frame-allowed', 'unsupported_scheme'],
    ['http://127.0.0.1:8000/dashboard', 'local_fixture_required'],
    ['http://example.com:8787/static-frame-allowed', 'local_fixture_required'],
    ['http://127.0.0.1:8787@evil.example', 'credentials_not_allowed'],
]);
