<?php

namespace App\Domain\Canvases\Services;

use App\Models\Canvas;
use RuntimeException;

class ProxyPreviewRenderer
{
    private const MAX_HTML_BYTES = 2_000_000;

    public function __construct(
        private readonly TargetHttpClient $targetHttpClient,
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
        $bridge = <<<'HTML'
<script>
(() => {
  const post = (type) => window.parent.postMessage({
    channel: 'canvascue.target-bridge',
    version: 1,
    type,
    payload: {
      href: window.location.href,
      path: window.location.pathname + window.location.search + window.location.hash,
      title: document.title,
      viewport: { width: window.innerWidth, height: window.innerHeight },
      scroll: { x: window.scrollX, y: window.scrollY }
    }
  }, '*');
  window.addEventListener('load', () => post('target:ready'));
  window.addEventListener('resize', () => post('target:viewport'));
  window.addEventListener('scroll', () => post('target:scroll'), { passive: true });
})();
</script>
HTML;

        $injection = "<base href=\"{$baseHref}\">\n{$bridge}";

        if (preg_match('/<head\\b[^>]*>/i', $html) === 1) {
            return preg_replace('/<head\\b([^>]*)>/i', "<head$1>\n{$injection}", $html, 1) ?? $html;
        }

        return "<!doctype html><html><head>{$injection}</head><body>{$html}</body></html>";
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
