<?php

namespace App\Domain\Canvases\Services;

use App\Models\Canvas;
use RuntimeException;

class ProxyPreviewRenderer
{
    private const MAX_HTML_BYTES = 2_000_000;

    public function __construct(
        private readonly TargetHttpClient $targetHttpClient,
        private readonly ProxyResourceUrl $proxyResourceUrl,
    ) {}

    public function render(Canvas $canvas): ProxyPreviewResult
    {
        $fetchResult = $this->targetHttpClient->fetch($canvas->normalized_url);

        if ($fetchResult->status < 200 || $fetchResult->status >= 400) {
            throw new RuntimeException('Target returned an unsupported HTTP status for proxy preview.');
        }

        if (! $this->isHtmlResponse($fetchResult->headers)) {
            throw new RuntimeException('Target did not return an HTML document for proxy preview.');
        }

        if (strlen($fetchResult->body) > self::MAX_HTML_BYTES) {
            throw new RuntimeException('Target HTML is too large for proxy preview.');
        }

        return new ProxyPreviewResult(
            html: $this->rewriteHtml($fetchResult->body, $fetchResult->finalUrl->normalized),
            finalUrl: $fetchResult->finalUrl->normalized,
        );
    }

    /**
     * @param  array<string, array<int, string>>  $headers
     */
    private function isHtmlResponse(array $headers): bool
    {
        $contentTypes = $headers['Content-Type'] ?? $headers['content-type'] ?? [];
        $contentType = strtolower(implode(';', $contentTypes));

        return $contentType === '' || str_contains($contentType, 'text/html') || str_contains($contentType, 'application/xhtml+xml');
    }

    private function rewriteHtml(string $html, string $finalUrl): string
    {
        $baseHref = e($this->baseHref($finalUrl));
        $bridge = TargetBridgeScript::html();

        $injection = $this->originalLocationScript($finalUrl)."\n<base href=\"{$baseHref}\">\n{$bridge}";

        $html = $this->rewriteResourceUrls($html, $finalUrl);

        if (preg_match('/<head\\b[^>]*>/i', $html) === 1) {
            return preg_replace('/<head\\b([^>]*)>/i', "<head$1>\n{$injection}", $html, 1) ?? $html;
        }

        return "<!doctype html><html><head>{$injection}</head><body>{$html}</body></html>";
    }

    private function rewriteResourceUrls(string $html, string $finalUrl): string
    {
        return preg_replace_callback(
            '/<(?:link|script|img)\b[^>]*>/i',
            function (array $tagMatches) use ($finalUrl): string {
                return preg_replace_callback(
                    '/\b(href|src)\s*=\s*(?:(["\'])(.*?)\2|([^\s>]+))/i',
                    function (array $attributeMatches) use ($finalUrl): string {
                        $url = ($attributeMatches[3] ?? '') !== ''
                            ? $attributeMatches[3]
                            : ($attributeMatches[4] ?? '');

                        if (str_starts_with($url, 'data:') || str_starts_with($url, 'blob:')) {
                            return $attributeMatches[0];
                        }

                        $absoluteUrl = $this->proxyResourceUrl->resolve($url, $finalUrl);
                        $proxiedUrl = e($this->proxyResourceUrl->signed($absoluteUrl));

                        return $attributeMatches[1].'="'.$proxiedUrl.'"';
                    },
                    $tagMatches[0],
                ) ?? $tagMatches[0];
            },
            $html
        ) ?? $html;
    }

    /**
     * Single-page apps (React/Next/Medium etc.) route on window.location. Inside the
     * proxy that is the proxy endpoint, so their router renders a 404. Before any site
     * script runs, present the original page path/query/hash (same origin, so allowed).
     */
    private function originalLocationScript(string $finalUrl): string
    {
        $parts = parse_url($finalUrl);
        $path = ($parts['path'] ?? '') !== '' ? $parts['path'] : '/';
        $location = $path
            .(isset($parts['query']) ? '?'.$parts['query'] : '')
            .(isset($parts['fragment']) ? '#'.$parts['fragment'] : '');
        $encoded = json_encode($location, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES);

        return "<script>try{history.replaceState(history.state,'',{$encoded});}catch(e){}</script>";
    }

    private function baseHref(string $finalUrl): string
    {
        $parts = parse_url($finalUrl);

        if (! isset($parts['scheme'], $parts['host'])) {
            return $finalUrl;
        }

        $port = isset($parts['port']) ? ':'.$parts['port'] : '';
        $path = $parts['path'] ?? '/';
        $directory = str_ends_with($path, '/') ? $path : dirname($path).'/';

        return "{$parts['scheme']}://{$parts['host']}{$port}{$directory}";
    }
}
