<?php

namespace App\Domain\Canvases\Actions;

use App\Domain\Analytics\Actions\RecordProductAnalyticsEvent;
use App\Domain\Analytics\Enums\ProductAnalyticsEventName;
use App\Domain\Canvases\Services\DirectIframeCompatibility;
use App\Domain\Canvases\Services\TargetHttpClient;
use App\Domain\Canvases\Services\UnsafeWebsiteUrlException;
use App\Models\Canvas;
use App\Models\User;
use Throwable;

class StoreDirectIframeCompatibility
{
    public function __construct(
        private readonly TargetHttpClient $targetHttpClient,
        private readonly DirectIframeCompatibility $directIframeCompatibility,
        private readonly RecordProductAnalyticsEvent $recordAnalytics,
    ) {}

    /** The member who triggered the check is the analytics actor; without one nothing is recorded. */
    public function handle(Canvas $canvas, string $appOrigin, bool $localFixtureOnly = false, ?User $actor = null): Canvas
    {
        $scope = $localFixtureOnly ? 'local_fixture' : 'public_url';

        try {
            $probeResult = $localFixtureOnly
                ? $this->targetHttpClient->probeLocalFixtureHeaders($canvas->normalized_url)
                : $this->targetHttpClient->probeHeaders($canvas->normalized_url);
        } catch (Throwable $exception) {
            $this->recordOutcome($canvas, $actor, 'unreachable', $exception instanceof UnsafeWebsiteUrlException ? 'unsafe_url' : 'probe_failed', $scope);

            throw $exception;
        }

        $compatibility = $this->directIframeCompatibility->evaluate(
            targetUrl: $probeResult->finalUrl->normalized,
            status: $probeResult->status,
            headers: $probeResult->headers,
            appOrigin: $appOrigin,
        );

        $settings = $canvas->settings ?? [];
        data_set($settings, 'review_surface.iframe', [
            ...$compatibility->toArray(),
            'checkedAt' => now()->toISOString(),
            'checkedUrl' => $probeResult->finalUrl->normalized,
            'scope' => $scope,
        ]);

        $canvas->forceFill([
            'normalized_url' => $probeResult->finalUrl->normalized,
            'settings' => $settings,
        ])->save();

        $this->recordOutcome($canvas, $actor, $compatibility->state, $compatibility->reason, $scope);

        return $canvas;
    }

    private function recordOutcome(Canvas $canvas, ?User $actor, string $state, string $reason, string $scope): void
    {
        $workspace = $canvas->workspace;
        if ($actor === null || $workspace === null) {
            return;
        }

        $this->recordAnalytics->recordBestEffort($workspace, $actor, ProductAnalyticsEventName::ReviewCompatibilityChecked, [
            'state' => $state,
            'reason' => $reason,
            'scope' => $scope,
        ]);
    }
}
