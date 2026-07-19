<?php

namespace App\Domain\Canvases\Actions;

use App\Domain\Canvases\Services\DirectIframeCompatibility;
use App\Domain\Canvases\Services\TargetHttpClient;
use App\Models\Canvas;

class StoreDirectIframeCompatibility
{
    public function __construct(
        private readonly TargetHttpClient $targetHttpClient,
        private readonly DirectIframeCompatibility $directIframeCompatibility,
    ) {}

    public function handle(Canvas $canvas, string $appOrigin, bool $localFixtureOnly = false): Canvas
    {
        $probeResult = $localFixtureOnly
            ? $this->targetHttpClient->probeLocalFixtureHeaders($canvas->normalized_url)
            : $this->targetHttpClient->probeHeaders($canvas->normalized_url);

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
            'scope' => $localFixtureOnly ? 'local_fixture' : 'public_url',
        ]);

        $canvas->forceFill([
            'normalized_url' => $probeResult->finalUrl->normalized,
            'settings' => $settings,
        ])->save();

        return $canvas;
    }
}
