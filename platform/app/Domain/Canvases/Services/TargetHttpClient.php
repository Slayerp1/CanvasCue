<?php

namespace App\Domain\Canvases\Services;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TargetHttpClient
{
    public function __construct(
        private readonly WebsiteUrlSafety $urlSafety,
        private readonly int $maxRedirects = 5,
    ) {}

    /**
     * @param  array<string, string>  $headers  extra request headers (e.g. Accept); never cookies or auth
     */
    public function fetch(string $url, array $headers = []): TargetFetchResult
    {
        $safeUrl = $this->urlSafety->validate($url);
        $visitedUrls = [];

        for ($redirects = 0; $redirects <= $this->maxRedirects; $redirects++) {
            $visitedUrls[] = $safeUrl->normalized;
            $response = $this->request($safeUrl, $headers);

            if (! $this->isRedirect($response)) {
                return new TargetFetchResult(
                    finalUrl: $safeUrl,
                    status: $response->status(),
                    body: $response->body(),
                    headers: $response->headers(),
                    visitedUrls: $visitedUrls,
                );
            }

            if ($redirects === $this->maxRedirects) {
                throw new UnsafeWebsiteUrlException('too_many_redirects');
            }

            $location = $response->header('Location');

            if (! is_string($location) || trim($location) === '') {
                throw new UnsafeWebsiteUrlException('invalid_redirect');
            }

            $safeUrl = $this->urlSafety->validate($this->redirectUrl($safeUrl->normalized, $location));
        }

        Log::warning('TargetHttpClient fetch failed: too_many_redirects', [
            'original_url' => parse_url($url, PHP_URL_HOST),
        ]);
        throw new UnsafeWebsiteUrlException('too_many_redirects');
    }

    public function probeHeaders(string $url): TargetHeaderProbeResult
    {
        return $this->probeHeadersFromSafeUrl($this->urlSafety->validate($url));
    }

    public function probeLocalFixtureHeaders(string $url): TargetHeaderProbeResult
    {
        return $this->probeHeadersFromSafeUrl($this->urlSafety->validateLocalFixture($url), localFixtureOnly: true);
    }

    private function probeHeadersFromSafeUrl(SafeWebsiteUrl $safeUrl, bool $localFixtureOnly = false): TargetHeaderProbeResult
    {
        $visitedUrls = [];

        for ($redirects = 0; $redirects <= $this->maxRedirects; $redirects++) {
            $visitedUrls[] = $safeUrl->normalized;
            $response = $this->request($safeUrl);

            if (! $this->isRedirect($response)) {
                return new TargetHeaderProbeResult(
                    finalUrl: $safeUrl,
                    status: $response->status(),
                    headers: $response->headers(),
                    visitedUrls: $visitedUrls,
                );
            }

            if ($redirects === $this->maxRedirects) {
                throw new UnsafeWebsiteUrlException('too_many_redirects');
            }

            $location = $response->header('Location');

            if (! is_string($location) || trim($location) === '') {
                throw new UnsafeWebsiteUrlException('invalid_redirect');
            }

            $redirectUrl = $this->redirectUrl($safeUrl->normalized, $location);
            $safeUrl = $localFixtureOnly
                ? $this->urlSafety->validateLocalFixture($redirectUrl)
                : $this->urlSafety->validate($redirectUrl);
        }

        throw new UnsafeWebsiteUrlException('too_many_redirects');
    }

    /**
     * Status code of a link (broken-link scanner). HEAD first, GET when HEAD is not supported.
     * Same SSRF rules as page fetches: validated, IP-pinned, redirects re-validated, short timeouts; bodies are never downloaded.
     */
    public function linkStatus(string $url): int
    {
        $safeUrl = $this->urlSafety->validate($url);

        for ($redirects = 0; $redirects <= $this->maxRedirects; $redirects++) {
            $response = $this->quick($safeUrl, 'HEAD');
            if (in_array($response->status(), [403, 405, 501], true)) {
                $response = $this->quick($safeUrl, 'GET');
            }
            if (! $this->isRedirect($response)) {
                return $response->status();
            }
            $location = $response->header('Location');
            if (! is_string($location) || trim($location) === '') {
                return $response->status();
            }
            $safeUrl = $this->urlSafety->validate($this->redirectUrl($safeUrl->normalized, $location));
        }

        throw new UnsafeWebsiteUrlException('too_many_redirects');
    }

    /**
     * POST a JSON body to a webhook endpoint. No redirects are followed (a redirect counts as a failed
     * delivery), the connection is pinned to the validated IP, and the response body is ignored.
     *
     * @param  array<string, string>  $headers
     */
    public function postJson(string $url, string $body, array $headers): Response
    {
        $safeUrl = $this->urlSafety->validate($url);

        return Http::withOptions([
            'allow_redirects' => false,
            'curl' => $this->pinnedResolve($safeUrl),
        ])
            ->timeout(8)
            ->connectTimeout(4)
            ->withHeaders(array_merge(['User-Agent' => 'CanvasCue-Webhooks/1.0', 'Content-Type' => 'application/json'], $headers))
            ->withBody($body, 'application/json')
            ->post($safeUrl->normalized);
    }

    private function quick(SafeWebsiteUrl $url, string $method): Response
    {
        // Streamed: only the status line and headers are read, never the body.
        return Http::withOptions([
            'allow_redirects' => false,
            'stream' => true,
            'curl' => $this->pinnedResolve($url),
        ])
            ->timeout(6)
            ->connectTimeout(3)
            ->withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; CanvasCue/0.1; +link-check)', 'Accept' => '*/*'])
            ->send($method, $url->normalized);
    }

    /**
     * @param  array<string, string>  $headers
     */
    private function request(SafeWebsiteUrl $url, array $headers = []): Response
    {
        $maxBytes = max(1, (int) config('canvascue.proxy.max_response_bytes', 15 * 1024 * 1024));
        $allowed = array_intersect_key($headers, array_flip(['Accept', 'Accept-Language']));

        return Http::withOptions([
            'allow_redirects' => false,
            // Pin the connection to the IP validated by WebsiteUrlSafety (DNS rebinding defense).
            'curl' => $this->pinnedResolve($url),
            'on_headers' => function ($response) use ($maxBytes): void {
                $length = (int) $response->getHeaderLine('Content-Length');
                if ($length > $maxBytes) {
                    throw new UnsafeWebsiteUrlException('response_too_large');
                }
            },
            'progress' => function ($downloadTotal, $downloaded) use ($maxBytes): void {
                if ($downloaded > $maxBytes) {
                    throw new UnsafeWebsiteUrlException('response_too_large');
                }
            },
        ])
            ->timeout(10)
            ->connectTimeout(5)
            ->withHeaders(array_merge([
                'User-Agent' => 'Mozilla/5.0 (compatible; CanvasCue/0.1; +review-proxy)',
                'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
            ], $allowed))
            ->get($url->normalized);
    }

    /**
     * @return array<int, mixed>
     */
    private function pinnedResolve(SafeWebsiteUrl $url): array
    {
        if ($url->resolvedIps === [] || filter_var($url->host, FILTER_VALIDATE_IP) !== false) {
            return [];
        }

        $ip = $url->resolvedIps[0];
        $address = str_contains($ip, ':') ? '['.$ip.']' : $ip;

        return [CURLOPT_RESOLVE => ["{$url->host}:{$url->port}:{$address}"]];
    }

    private function isRedirect(Response $response): bool
    {
        return in_array($response->status(), [301, 302, 303, 307, 308], true);
    }

    private function redirectUrl(string $baseUrl, string $location): string
    {
        $location = trim($location);

        if (parse_url($location, PHP_URL_SCHEME) !== null) {
            return $location;
        }

        $base = parse_url($baseUrl);

        if (! isset($base['scheme'], $base['host'])) {
            throw new UnsafeWebsiteUrlException('invalid_redirect');
        }

        if (str_starts_with($location, '//')) {
            return "{$base['scheme']}:{$location}";
        }

        $origin = "{$base['scheme']}://{$base['host']}";
        $port = $base['port'] ?? null;

        if ($port !== null) {
            $origin .= ":{$port}";
        }

        if (str_starts_with($location, '/')) {
            return "{$origin}{$location}";
        }

        $basePath = $base['path'] ?? '/';
        $directory = preg_replace('#/[^/]*$#', '/', $basePath) ?: '/';

        return "{$origin}{$directory}{$location}";
    }
}
