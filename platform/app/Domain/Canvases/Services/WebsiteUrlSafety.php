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

    private function isPublicIp(string $ip): bool
    {
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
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
