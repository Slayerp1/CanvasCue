<?php

namespace App\Domain\Canvases\Services;

class DirectIframeCompatibility
{
    /**
     * @param  array<string, string|array<int, string>>  $headers
     */
    public function evaluate(string $targetUrl, int $status, array $headers, string $appOrigin): DirectIframeCompatibilityResult
    {
        if ($status < 200 || $status >= 400) {
            return DirectIframeCompatibilityResult::blocked(
                'target_http_status',
                "The target page returned HTTP {$status}.",
            );
        }

        $xFrameOptions = $this->header($headers, 'x-frame-options');

        if ($xFrameOptions !== null) {
            $normalized = strtolower(trim($xFrameOptions));

            if ($normalized === 'deny') {
                return DirectIframeCompatibilityResult::blocked(
                    'x_frame_options_deny',
                    'The target page blocks iframe embedding with X-Frame-Options: DENY.',
                );
            }

            if ($normalized === 'sameorigin' && $this->origin($targetUrl) !== $this->normalizeOrigin($appOrigin)) {
                return DirectIframeCompatibilityResult::blocked(
                    'x_frame_options_sameorigin',
                    'The target page only allows iframe embedding from its own origin.',
                );
            }
        }

        $contentSecurityPolicy = $this->header($headers, 'content-security-policy');
        $frameAncestors = $contentSecurityPolicy === null ? null : $this->frameAncestors($contentSecurityPolicy);

        if ($frameAncestors !== null && ! $this->frameAncestorsAllowApp($frameAncestors, $targetUrl, $appOrigin)) {
            return DirectIframeCompatibilityResult::blocked(
                'csp_frame_ancestors',
                'The target page blocks iframe embedding with Content-Security-Policy frame-ancestors.',
            );
        }

        return DirectIframeCompatibilityResult::candidate(
            'No iframe-blocking response headers were detected. Browser loading must still be verified.',
        );
    }

    /**
     * @param  array<string, string|array<int, string>>  $headers
     */
    private function header(array $headers, string $name): ?string
    {
        foreach ($headers as $headerName => $value) {
            if (strtolower($headerName) !== $name) {
                continue;
            }

            return is_array($value) ? implode(', ', $value) : $value;
        }

        return null;
    }

    private function frameAncestors(string $contentSecurityPolicy): ?array
    {
        foreach (explode(';', $contentSecurityPolicy) as $directive) {
            $parts = preg_split('/\s+/', trim($directive));

            if (! is_array($parts) || strtolower($parts[0] ?? '') !== 'frame-ancestors') {
                continue;
            }

            return array_values(array_filter(array_slice($parts, 1)));
        }

        return null;
    }

    private function frameAncestorsAllowApp(array $sources, string $targetUrl, string $appOrigin): bool
    {
        $normalizedAppOrigin = $this->normalizeOrigin($appOrigin);
        $targetOrigin = $this->origin($targetUrl);

        foreach ($sources as $source) {
            $source = trim((string) $source);

            if ($source === "'none'") {
                return false;
            }

            if ($source === '*') {
                return true;
            }

            if ($source === "'self'" && $targetOrigin === $normalizedAppOrigin) {
                return true;
            }

            if ($this->normalizeOrigin($source) === $normalizedAppOrigin) {
                return true;
            }
        }

        return false;
    }

    private function origin(string $url): ?string
    {
        $parts = parse_url($url);

        if (! isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        $origin = strtolower($parts['scheme']).'://'.strtolower($parts['host']);

        if (isset($parts['port'])) {
            $origin .= ':'.$parts['port'];
        }

        return $origin;
    }

    private function normalizeOrigin(string $origin): ?string
    {
        return $this->origin($origin);
    }
}
