<?php

namespace App\Domain\Canvases\Services;

use App\Models\Canvas;
use Illuminate\Http\Response;

/**
 * Serves one canvas's target site on its capability proxy origin (ADR-007).
 * The request path mirrors the target path, so client-side routers see the real URL.
 */
class ReviewProxySite
{
    private const REWRITABLE_TYPES = ['text/html', 'application/xhtml+xml', 'text/css', 'javascript', 'ecmascript'];

    /** Fetch destinations that are page documents and get the comment bridge. */
    private const DOCUMENT_DESTINATIONS = ['document', 'iframe', 'frame', 'embed', 'object'];

    /** Streamed media is loaded straight from the site: too large and range-requested to buffer here. */
    private const MEDIA_DESTINATIONS = ['video', 'audio', 'track'];

    private const MEDIA_EXTENSIONS = ['mp4', 'm4v', 'webm', 'ogv', 'mov', 'mp3', 'm4a', 'aac', 'wav', 'oga', 'ogg', 'flac'];

    public function __construct(
        private readonly TargetHttpClient $targetHttpClient,
        private readonly ReviewProxyOrigin $proxyOrigin,
    ) {}

    /**
     * @param  string|null  $fetchDest  the browser's Sec-Fetch-Dest header ("document", "iframe", "empty", "video", ...)
     */
    public function respond(Canvas $canvas, string $pathInfo, ?string $queryString, ?string $accept, ?string $fetchDest = null): Response
    {
        $canvasOrigin = $this->originOf($canvas->normalized_url);

        if ($canvasOrigin === null) {
            return $this->errorPage(404, 'This canvas has no website to show.');
        }

        $path = $pathInfo === '' ? '/' : $pathInfo;
        $targetUrl = $canvasOrigin.$path.($queryString !== null && $queryString !== '' ? '?'.$queryString : '');
        $fetchDest = $fetchDest !== null ? strtolower(trim($fetchDest)) : null;

        // Video and audio go straight to the site (only ever the canvas's own, already validated origin):
        // CanvasCue never fetches them, so there is no server-side request and no buffering of large files.
        if ($this->isMedia($path, $fetchDest)) {
            return response('', 302)
                ->header('Location', $targetUrl)
                ->header('Referrer-Policy', 'no-referrer')
                ->header('Cache-Control', 'private, max-age=300');
        }

        try {
            $result = $this->targetHttpClient->fetch($targetUrl, $accept ? ['Accept' => $accept] : []);
        } catch (UnsafeWebsiteUrlException $exception) {
            return $this->errorPage($exception->reason === 'response_too_large' ? 413 : 403, $exception->reason === 'response_too_large'
                ? 'This resource is too large to show in the review.'
                : 'CanvasCue blocked this address during safety checks.');
        } catch (\Throwable) {
            return $this->errorPage(502, 'CanvasCue could not reach this website.');
        }

        $finalUrl = $result->finalUrl->normalized;
        $finalOrigin = $this->originOf($finalUrl);

        // A same-origin redirect (e.g. /about -> /about/) is reflected so the frame's URL stays truthful.
        if ($finalOrigin === $canvasOrigin && $finalUrl !== $targetUrl) {
            $parts = parse_url($finalUrl);

            return response('', 302)->header('Location', ($parts['path'] ?? '/').(isset($parts['query']) ? '?'.$parts['query'] : ''));
        }

        $contentType = $this->header($result->headers, 'Content-Type') ?? 'application/octet-stream';
        $isHtml = str_contains(strtolower($contentType), 'text/html') || str_contains(strtolower($contentType), 'application/xhtml+xml');
        $body = $result->body;

        if ($this->isRewritable($contentType)) {
            $body = $this->relativizeOrigins($body, array_filter([$canvasOrigin, $finalOrigin]));
        }

        // Only page documents get the bridge. HTML fragments that the site loads with fetch() (menus,
        // footers, partials) must stay untouched, or the site renders the injected script as content.
        if ($isHtml && $this->isDocument($body, $fetchDest)) {
            $body = $this->injectBridge($body);
        }

        $response = response($body, $result->status)
            ->header('Content-Type', $contentType)
            ->header('Referrer-Policy', 'no-referrer')
            ->header('X-Content-Type-Options', 'nosniff')
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Cache-Control', $isHtml ? 'no-store' : 'private, max-age=300');

        if ($isHtml) {
            $response->header('Content-Security-Policy', 'frame-ancestors '.$this->frameAncestorList());
        }

        return $response;
    }

    public function errorPage(int $status, string $message): Response
    {
        $safe = e($message);
        $html = <<<HTML
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Review preview unavailable</title>
<style>body{font-family:system-ui,-apple-system,sans-serif;margin:0;min-height:100vh;display:grid;place-items:center;color:#242424;background:#fff}main{max-width:480px;text-align:center;padding:32px}h1{font-size:20px;margin:0 0 8px}p{color:#666;line-height:1.5;margin:0}</style>
</head><body><main><h1>Preview unavailable</h1><p>{$safe}</p></main></body></html>
HTML;

        return response($html, $status)
            ->header('Content-Type', 'text/html; charset=UTF-8')
            ->header('Cache-Control', 'no-store')
            ->header('Referrer-Policy', 'no-referrer')
            ->header('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'; frame-ancestors ".$this->frameAncestorList());
    }

    /**
     * Turn absolute URLs on the target origin(s) into root-relative ones so links, assets and
     * same-site API calls stay on the proxy origin. Handles http/https/protocol-relative and
     * JSON-escaped (https:\/\/host) forms; a boundary check avoids matching longer hostnames.
     *
     * @param  list<string>  $origins
     */
    public function relativizeOrigins(string $body, array $origins): string
    {
        $hosts = [];
        foreach (array_unique($origins) as $origin) {
            $parts = parse_url($origin);
            if (! isset($parts['host'])) {
                continue;
            }
            $hosts[] = preg_quote($parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : ''), '#');
        }

        if ($hosts === []) {
            return $body;
        }

        $hostAlternation = implode('|', $hosts);
        $prefix = '#(?:https?:)?\\\\?/\\\\?/(?:'.$hostAlternation.')';

        // "https://host/path" -> "/path" (also "https:\/\/host\/path" -> "\/path").
        $body = preg_replace($prefix.'(?=\\\\?/)#i', '', $body) ?? $body;

        // "https://host" with nothing after it -> "/".
        return preg_replace($prefix.'(?=["\'?\#\s<>)]|$)#i', '/', $body) ?? $body;
    }

    private function injectBridge(string $html): string
    {
        $bridge = TargetBridgeScript::html();

        if (preg_match('/<head\b[^>]*>/i', $html) === 1) {
            return preg_replace('/<head\b([^>]*)>/i', "<head$1>\n{$bridge}", $html, 1) ?? $html;
        }
        if (preg_match('/<body\b[^>]*>/i', $html) === 1) {
            return preg_replace('/<body\b([^>]*)>/i', "<body$1>\n{$bridge}", $html, 1) ?? $html;
        }

        return $bridge.$html;
    }

    private function isDocument(string $html, ?string $fetchDest): bool
    {
        if ($fetchDest !== null && $fetchDest !== '') {
            return in_array($fetchDest, self::DOCUMENT_DESTINATIONS, true);
        }

        // No Sec-Fetch-Dest (older browsers): treat markup with a document structure as a page.
        return preg_match('/<(?:!doctype\s+html|html|head|body)\b/i', $html) === 1;
    }

    private function isMedia(string $path, ?string $fetchDest): bool
    {
        if ($fetchDest !== null && in_array($fetchDest, self::MEDIA_DESTINATIONS, true)) {
            return true;
        }
        if ($fetchDest !== null && $fetchDest !== '' && $fetchDest !== 'empty') {
            return false;
        }

        return in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), self::MEDIA_EXTENSIONS, true);
    }

    private function isRewritable(string $contentType): bool
    {
        $type = strtolower($contentType);

        foreach (self::REWRITABLE_TYPES as $candidate) {
            if (str_contains($type, $candidate)) {
                return true;
            }
        }

        return false;
    }

    private function originOf(string $url): ?string
    {
        $parts = parse_url($url);

        if (! isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        return strtolower($parts['scheme']).'://'.strtolower($parts['host']).(isset($parts['port']) ? ':'.$parts['port'] : '');
    }

    /**
     * @param  array<string, mixed>  $headers
     */
    private function header(array $headers, string $name): ?string
    {
        foreach ($headers as $key => $value) {
            if (strcasecmp((string) $key, $name) === 0) {
                $first = is_array($value) ? ($value[0] ?? null) : $value;

                return is_string($first) ? $first : null;
            }
        }

        return null;
    }

    private function frameAncestorList(): string
    {
        $ancestors = $this->proxyOrigin->frameAncestors();

        return $ancestors === [] ? "'none'" : implode(' ', $ancestors);
    }
}
