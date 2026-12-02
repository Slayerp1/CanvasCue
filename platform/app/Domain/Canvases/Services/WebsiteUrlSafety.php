<?php

namespace App\Domain\Canvases\Services;

use Closure;

class WebsiteUrlSafety
{
    /** @var list<int> */
    private const ALLOWED_PORTS = [80, 443];

    /** @var list<int> */
    private const LOCAL_FIXTURE_PORTS = [8787, 8788];

    /**
     * @param  Closure(string): list<string>|null  $resolver
     */
    public function __construct(private readonly ?Closure $resolver = null) {}

    public function validate(string $url): SafeWebsiteUrl
    {
        $original = trim($url);

        if ($original === '') {
            throw new UnsafeWebsiteUrlException('empty_url');
        }

        $parts = parse_url($original);

        if ($parts === false || ! isset($parts['scheme'], $parts['host'])) {
            throw new UnsafeWebsiteUrlException('invalid_url');
        }

        $scheme = strtolower($parts['scheme']);

        if (! in_array($scheme, ['http', 'https'], true)) {
            throw new UnsafeWebsiteUrlException('unsupported_scheme');
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new UnsafeWebsiteUrlException('credentials_not_allowed');
        }

        $host = $this->normalizeHost($parts['host']);
        $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);

        if (! in_array($port, self::ALLOWED_PORTS, true)) {
            throw new UnsafeWebsiteUrlException('unsupported_port');
        }

        $resolvedIps = $this->resolveHost($host);

        if ($resolvedIps === []) {
            throw new UnsafeWebsiteUrlException('host_not_resolved');
        }

        foreach ($resolvedIps as $ip) {
            if (! $this->isPublicIp($ip)) {
                throw new UnsafeWebsiteUrlException('blocked_ip_range');
            }
        }

        return new SafeWebsiteUrl(
            original: $original,
            normalized: $this->normalizedUrl($scheme, $host, $port, $parts),
            scheme: $scheme,
            host: $host,
            port: $port,
            resolvedIps: $resolvedIps,
        );
    }

    public function validateLocalFixture(string $url): SafeWebsiteUrl
    {
        $original = trim($url);
        $parts = parse_url($original);

        if ($parts === false || ! isset($parts['scheme'], $parts['host'])) {
            throw new UnsafeWebsiteUrlException('invalid_url');
        }

        $scheme = strtolower($parts['scheme']);

        if ($scheme !== 'http') {
            throw new UnsafeWebsiteUrlException('unsupported_scheme');
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new UnsafeWebsiteUrlException('credentials_not_allowed');
        }

        $host = $this->normalizeHost($parts['host']);
        $port = $parts['port'] ?? 80;

        if (! in_array($host, ['127.0.0.1', 'localhost'], true) || ! in_array($port, self::LOCAL_FIXTURE_PORTS, true)) {
            throw new UnsafeWebsiteUrlException('local_fixture_required');
        }

        return new SafeWebsiteUrl(
            original: $original,
            normalized: $this->normalizedUrl($scheme, $host, $port, $parts),
            scheme: $scheme,
            host: $host,
            port: $port,
            resolvedIps: [$host],
        );
    }

    private function normalizeHost(string $host): string
    {
        $host = strtolower(trim($host, "[] \t\n\r\0\x0B."));

        if ($host === '' || str_contains($host, "\0")) {
            throw new UnsafeWebsiteUrlException('invalid_host');
        }

        if (function_exists('idn_to_ascii')) {
            $asciiHost = idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);

            if ($asciiHost !== false) {
                $host = strtolower($asciiHost);
            }
        }

        return $host;
    }

    /**
     * @return list<string>
     */
    private function resolveHost(string $host): array
    {
        if ($this->isIpAddress($host)) {
            return [$host];
        }

        if ($this->resolver !== null) {
            return array_values(array_unique(($this->resolver)($host)));
        }

        $records = dns_get_record($host, DNS_A + DNS_AAAA);

        return array_values(array_unique(array_filter(array_map(
            fn (array $record): ?string => $record['ip'] ?? $record['ipv6'] ?? null,
            $records === false ? [] : $records,
        ))));
    }

    private function isIpAddress(string $host): bool
    {
        return filter_var($host, FILTER_VALIDATE_IP) !== false;
    }

    /**
     * Non-public IPv4 ranges (RFC 6890 special-purpose and more). PHP's FILTER_FLAG_NO_PRIV_RANGE and
     * NO_RES_RANGE alone miss several of these, such as carrier-grade NAT, which holds Alibaba Cloud's
     * metadata service at 100.100.100.200.
     */
    private const BLOCKED_IPV4 = [
        '0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16', '172.16.0.0/12',
        '192.0.0.0/24', '192.0.2.0/24', '192.88.99.0/24', '192.168.0.0/16', '198.18.0.0/15',
        '198.51.100.0/24', '203.0.113.0/24', '224.0.0.0/4', '240.0.0.0/4',
    ];

    /** Non-public IPv6 ranges; addresses that embed an IPv4 address are checked as that IPv4 address. */
    private const BLOCKED_IPV6 = [
        '::/128', '::1/128', '100::/64', '2001::/23', '2001:db8::/32', 'fc00::/7', 'fe80::/10', 'fec0::/10', 'ff00::/8',
    ];

    private function isPublicIp(string $ip): bool
    {
        $binary = @inet_pton($ip);
        if ($binary === false) {
            return false;
        }

        if (strlen($binary) === 16) {
            $embedded = $this->embeddedIpv4($binary);
            if ($embedded !== null) {
                return $this->isPublicIp($embedded);
            }
            $blocked = self::BLOCKED_IPV6;
        } else {
            $blocked = self::BLOCKED_IPV4;
        }

        foreach ($blocked as $cidr) {
            if ($this->inCidr($binary, $cidr)) {
                return false;
            }
        }

        // Belt and braces: PHP's own private and reserved range check must also pass.
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
    }

    /**
     * The IPv4 address inside IPv4-mapped (::ffff:a.b.c.d), IPv4-compatible (::a.b.c.d), NAT64
     * (64:ff9b::/96) and 6to4 (2002::/16) addresses; a dual-stack socket would connect to it.
     */
    private function embeddedIpv4(string $binary): ?string
    {
        $prefix12 = substr($binary, 0, 12);
        if ($prefix12 === str_repeat("\0", 10)."\xff\xff"
            || ($prefix12 === str_repeat("\0", 12) && substr($binary, 12) !== "\0\0\0\0" && substr($binary, 12) !== "\0\0\0\1")
            || $prefix12 === "\0\x64\xff\x9b".str_repeat("\0", 8)) {
            return (string) inet_ntop(substr($binary, 12, 4));
        }
        if (substr($binary, 0, 2) === "\x20\x02") {
            return (string) inet_ntop(substr($binary, 2, 4));
        }

        return null;
    }

    private function inCidr(string $binary, string $cidr): bool
    {
        [$network, $bits] = explode('/', $cidr);
        $networkBinary = inet_pton($network);
        if ($networkBinary === false || strlen($networkBinary) !== strlen($binary)) {
            return false;
        }

        $bits = (int) $bits;
        $bytes = intdiv($bits, 8);
        if (substr($binary, 0, $bytes) !== substr($networkBinary, 0, $bytes)) {
            return false;
        }
        $remainder = $bits % 8;
        if ($remainder === 0) {
            return true;
        }
        $mask = (0xFF << (8 - $remainder)) & 0xFF;

        return (ord($binary[$bytes]) & $mask) === (ord($networkBinary[$bytes]) & $mask);
    }

    /**
     * @param  array<string, mixed>  $parts
     */
    private function normalizedUrl(string $scheme, string $host, int $port, array $parts): string
    {
        $path = $parts['path'] ?? '/';
        $path = $path === '' ? '/' : $path;
        $query = isset($parts['query']) ? "?{$parts['query']}" : '';
        $portSegment = ($scheme === 'http' && $port === 80) || ($scheme === 'https' && $port === 443) ? '' : ":{$port}";

        return "{$scheme}://{$host}{$portSegment}{$path}{$query}";
    }
}
