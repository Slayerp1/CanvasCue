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

    public function fetch(string $url): TargetFetchResult
    {
        $safeUrl = $this->urlSafety->validate($url);
        $visitedUrls = [];

        for ($redirects = 0; $redirects <= $this->maxRedirects; $redirects++) {
            $visitedUrls[] = $safeUrl->normalized;
            $response = $this->request($safeUrl);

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

    private function request(SafeWebsiteUrl $url): Response
    {
        return Http::withOptions([
            'allow_redirects' => false,
        ])
            ->timeout(10)
            ->connectTimeout(5)
            ->withHeaders([
                'User-Agent' => 'CanvasCue/0.1 URL Safety Probe',
                'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
            ])
            ->get($url->normalized);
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
