<?php

namespace App\Domain\Canvases\Actions;

use App\Models\Canvas;
use App\Models\RenderJob;

class BuildReviewSurfaceState
{
    public function handle(Canvas $canvas, ?RenderJob $latestRenderJob): array
    {
        $iframeState = $this->iframeState($canvas);

        return [
            'mode' => 'browse',
            'viewport' => 'desktop',
            'target' => [
                'strategy' => 'direct_iframe_pending',
                'status' => $latestRenderJob?->status ?? 'not_checked',
                'message' => $latestRenderJob?->safe_message,
                'finalUrl' => $latestRenderJob?->result['final_url'] ?? null,
                'iframe' => $iframeState,
            ],
            'counts' => [
                'totalThreads' => 0,
                'active' => 0,
                'inProgress' => 0,
                'inReview' => 0,
                'resolved' => 0,
            ],
            'viewportPresets' => [
                ['id' => 'desktop', 'label' => 'Desktop', 'width' => 1440, 'height' => 900],
                ['id' => 'tablet', 'label' => 'Tablet', 'width' => 768, 'height' => 1024],
                ['id' => 'mobile', 'label' => 'Mobile', 'width' => 390, 'height' => 844],
            ],
        ];
    }

    private function iframeState(Canvas $canvas): array
    {
        $default = [
            'state' => 'not_enabled',
            'canAttempt' => false,
            'src' => null,
            'reason' => 'fixture_coverage_required',
            'safeMessage' => 'Direct iframe loading is disabled until deterministic fixture coverage verifies compatibility detection.',
            'sandbox' => $this->sandbox(),
        ];

        $stored = data_get($canvas->settings, 'review_surface.iframe');

        if (! is_array($stored)) {
            return $default;
        }

        if (! $this->isLocalFixtureUrl($canvas->normalized_url)) {
            return [
                ...$default,
                'reason' => 'local_fixture_required',
                'safeMessage' => 'Iframe preview states are currently limited to the local review-surface fixtures.',
            ];
        }

        $state = (string) ($stored['state'] ?? 'unknown');

        if (! in_array($state, ['candidate', 'blocked'], true)) {
            return $default;
        }

        return [
            'state' => $state,
            'canAttempt' => $state === 'candidate' && (bool) ($stored['canAttempt'] ?? false),
            'src' => $state === 'candidate' && (bool) ($stored['canAttempt'] ?? false) ? $canvas->normalized_url : null,
            'reason' => (string) ($stored['reason'] ?? 'unknown'),
            'safeMessage' => (string) ($stored['safeMessage'] ?? 'No iframe compatibility message was recorded.'),
            'sandbox' => $this->sandbox(),
        ];
    }

    private function isLocalFixtureUrl(string $url): bool
    {
        $host = parse_url($url, PHP_URL_HOST);
        $port = parse_url($url, PHP_URL_PORT);

        return in_array($host, ['127.0.0.1', 'localhost'], true)
            && in_array($port, [8787, 8788], true);
    }

    private function sandbox(): array
    {
        return [
            'allow-same-origin',
            'allow-scripts',
            'allow-forms',
            'allow-popups',
        ];
    }
}
