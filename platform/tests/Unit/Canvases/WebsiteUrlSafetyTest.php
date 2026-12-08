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

test('it blocks internal addresses hidden in IPv6 forms and ranges PHP filters miss', function (string $ip) {
    safetyWithIps(['sneaky.example' => [$ip]])->validate('https://sneaky.example/');
})->throws(UnsafeWebsiteUrlException::class, 'blocked_ip_range')->with([
    'ipv4-mapped loopback' => ['::ffff:127.0.0.1'],
    'ipv4-mapped loopback, hex' => ['::ffff:7f00:1'],
    'ipv4-mapped cloud metadata' => ['::ffff:169.254.169.254'],
    'ipv4-compatible loopback' => ['::127.0.0.1'],
    'nat64 cloud metadata' => ['64:ff9b::a9fe:a9fe'],
    '6to4 loopback' => ['2002:7f00:1::'],
    'alibaba metadata (cgnat)' => ['100.100.100.200'],
    'carrier-grade nat' => ['100.64.0.1'],
    'benchmarking' => ['198.18.0.1'],
    'ietf protocol assignments' => ['192.0.0.1'],
    'multicast v4' => ['224.0.0.1'],
    'multicast v6' => ['ff02::1'],
    'unique local v6' => ['fd00::1'],
    'documentation v6' => ['2001:db8::1'],
]);

test('literal internal IPv6 hosts are blocked too', function () {
    safetyWithIps([])->validate('http://[::ffff:169.254.169.254]/');
})->throws(UnsafeWebsiteUrlException::class, 'blocked_ip_range');

test('public addresses, including public IPv4 written as IPv6, are still allowed', function (string $ip) {
    expect(safetyWithIps(['fine.example' => [$ip]])->validate('https://fine.example/')->normalized)->toBe('https://fine.example/');
})->with([
    ['8.8.8.8'],
    ['2606:4700:4700::1111'],
    ['::ffff:8.8.8.8'],
    ['2002:808:808::1'],
]);

test('it rejects non http schemes, with or without a host', function (string $url, string $reason) {
    expect(fn () => safetyWithIps(['example.com' => ['93.184.216.34']])->validate($url))
        ->toThrow(UnsafeWebsiteUrlException::class, $reason);
})->with([
    'file, no host' => ['file:///etc/passwd', 'invalid_url'],
    'file, with host' => ['file://localhost/etc/passwd', 'unsupported_scheme'],
    'javascript' => ['javascript:alert(document.cookie)', 'invalid_url'],
    'data' => ['data:text/html,<script>alert(1)</script>', 'invalid_url'],
    'gopher' => ['gopher://example.com/_GET', 'unsupported_scheme'],
    'ftp' => ['ftp://example.com/file', 'unsupported_scheme'],
]);

test('it blocks IPv6 link-local addresses, resolved or literal', function (string $url, array $ips) {
    expect(fn () => safetyWithIps($ips)->validate($url))
        ->toThrow(UnsafeWebsiteUrlException::class, 'blocked_ip_range');
})->with([
    'resolved' => ['https://printer.example/', ['printer.example' => ['fe80::1']]],
    'resolved, upper end of fe80::/10' => ['https://printer.example/', ['printer.example' => ['febf::1']]],
    'literal' => ['http://[fe80::1]/', []],
    'mixed with a public address' => ['https://dual.example/', ['dual.example' => ['2606:4700:4700::1111', 'fe80::1']]],
]);

test('it never accepts a literal IPv6 host with a zone id', function () {
    safetyWithIps([])->validate('http://[fe80::1%25eth0]/');
})->throws(UnsafeWebsiteUrlException::class);
