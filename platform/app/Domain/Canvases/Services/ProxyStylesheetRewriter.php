<?php

namespace App\Domain\Canvases\Services;

class ProxyStylesheetRewriter
{
    public function __construct(
        private readonly ProxyResourceUrl $proxyResourceUrl,
    ) {}

    public function rewrite(string $css, string $stylesheetUrl): string
    {
        $css = preg_replace_callback(
            '/url\(\s*(["\']?)([^)"\']+)\1\s*\)/i',
            fn (array $matches): string => $this->rewriteUrlFunction($matches, $stylesheetUrl),
            $css,
        ) ?? $css;

        return preg_replace_callback(
            '/@import\s+(["\'])([^"\']+)\1/i',
            fn (array $matches): string => '@import "'.$this->signedUrl($matches[2], $stylesheetUrl).'"',
            $css,
        ) ?? $css;
    }

    /** @param array<int, string> $matches */
    private function rewriteUrlFunction(array $matches, string $stylesheetUrl): string
    {
        $url = trim($matches[2]);

        if ($this->shouldRemainUnchanged($url)) {
            return $matches[0];
        }

        return 'url("'.addcslashes($this->signedUrl($url, $stylesheetUrl), '"\\').'"'.')';
    }

    private function signedUrl(string $url, string $stylesheetUrl): string
    {
        return $this->proxyResourceUrl->signed(
            $this->proxyResourceUrl->resolve(trim($url), $stylesheetUrl),
        );
    }

    private function shouldRemainUnchanged(string $url): bool
    {
        return $url === ''
            || str_starts_with($url, 'data:')
            || str_starts_with($url, 'blob:')
            || str_starts_with($url, '#');
    }
}
