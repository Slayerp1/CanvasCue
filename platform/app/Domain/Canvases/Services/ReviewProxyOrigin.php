<?php

namespace App\Domain\Canvases\Services;

use App\Models\Canvas;
use Illuminate\Support\Carbon;

/**
 * Mints and verifies capability hostnames for the separate-origin review proxy (ADR-007).
 *
 * Host label: {canvas-ulid}-{kind}{expiry-base36}-{hmac24}
 *   kind: "m" (workspace member) or "g" (guest / public viewer)
 *   expiry: unix seconds in base36, aligned to rolling 2-hour windows (valid 2–4 h)
 *   hmac: first 24 hex chars (96 bits) of HMAC-SHA256 over canvas|kind|expiry with the app key
 */
class ReviewProxyOrigin
{
    public const KIND_MEMBER = 'm';

    public const KIND_GUEST = 'g';

    private const WINDOW_SECONDS = 7200;

    public function enabled(): bool
    {
        return $this->domain() !== null;
    }

    public function domain(): ?string
    {
        $domain = config('canvascue.proxy.domain');

        return is_string($domain) && trim($domain) !== '' ? strtolower(trim($domain)) : null;
    }

    /**
     * Proxy URL showing $targetUrl (must be on the canvas origin) inside the proxy for one canvas.
     */
    public function urlFor(Canvas $canvas, string $kind, ?string $targetUrl = null): string
    {
        $targetUrl ??= $canvas->normalized_url;
        $parts = parse_url($targetUrl);
        $path = ($parts['path'] ?? '') !== '' ? $parts['path'] : '/';
        $query = isset($parts['query']) ? '?'.$parts['query'] : '';

        return $this->originFor($canvas, $kind).$path.$query;
    }

    public function originFor(Canvas $canvas, string $kind): string
    {
        $scheme = config('canvascue.proxy.scheme', 'http') === 'https' ? 'https' : 'http';
        $port = config('canvascue.proxy.port');
        $portSuffix = $port !== null && $port !== '' && ! in_array((int) $port, [80, 443], true) ? ':'.(int) $port : '';

        return $scheme.'://'.$this->hostLabel($canvas, $kind).'.'.$this->domain().$portSuffix;
    }

    public function hostLabel(Canvas $canvas, string $kind, ?Carbon $now = null): string
    {
        $kind = $kind === self::KIND_GUEST ? self::KIND_GUEST : self::KIND_MEMBER;
        $now ??= Carbon::now();
        // Rolling windows keep the iframe URL stable across page reloads for up to 2 hours.
        $expiry = (intdiv($now->getTimestamp(), self::WINDOW_SECONDS) + 2) * self::WINDOW_SECONDS;
        $canvasId = strtolower($canvas->public_id);

        return $canvasId.'-'.$kind.base_convert((string) $expiry, 10, 36).'-'.$this->signature($canvasId, $kind, $expiry);
    }

    /**
     * Parse and verify a host label. Returns [canvas public id, kind] or null when invalid/expired.
     *
     * @return array{0: string, 1: string}|null
     */
    public function verify(string $label, ?Carbon $now = null): ?array
    {
        if (preg_match('/^([0-9a-hjkmnp-tv-z]{26})-([mg])([0-9a-z]{1,10})-([0-9a-f]{24})$/', strtolower($label), $m) !== 1) {
            return null;
        }

        [, $canvasId, $kind, $expiry36, $signature] = $m;
        $expiry = (int) base_convert($expiry36, 36, 10);

        if (! hash_equals($this->signature($canvasId, $kind, $expiry), $signature)) {
            return null;
        }

        if ($expiry <= ($now ?? Carbon::now())->getTimestamp()) {
            return null;
        }

        return [strtoupper($canvasId), $kind];
    }

    /**
     * Origins allowed to frame proxied pages.
     *
     * @return list<string>
     */
    public function frameAncestors(): array
    {
        $configured = config('canvascue.proxy.frame_ancestors', []);

        if (is_array($configured) && $configured !== []) {
            return array_values($configured);
        }

        $appUrl = parse_url((string) config('app.url'));

        return isset($appUrl['scheme'], $appUrl['host'])
            ? [$appUrl['scheme'].'://'.$appUrl['host'].(isset($appUrl['port']) ? ':'.$appUrl['port'] : '')]
            : [];
    }

    private function signature(string $canvasId, string $kind, int $expiry): string
    {
        $key = (string) config('app.key');

        return substr(hash_hmac('sha256', "review-proxy|{$canvasId}|{$kind}|{$expiry}", $key), 0, 24);
    }
}
