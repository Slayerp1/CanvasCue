<?php

namespace App\Domain\Canvases\Actions;

use App\Domain\Canvases\Services\DirectIframeCompatibility;
use App\Domain\Canvases\Services\DirectIframeCompatibilityResult;
use App\Domain\Canvases\Services\TargetHttpClient;

class ProbeDirectIframeCompatibility
{
    public function __construct(
        private readonly TargetHttpClient $targetHttpClient,
        private readonly DirectIframeCompatibility $directIframeCompatibility,
    ) {}

    public function handle(string $targetUrl, string $appOrigin): DirectIframeCompatibilityResult
    {
        $probeResult = $this->targetHttpClient->probeHeaders($targetUrl);

        return $this->directIframeCompatibility->evaluate(
            targetUrl: $probeResult->finalUrl->normalized,
            status: $probeResult->status,
            headers: $probeResult->headers,
            appOrigin: $appOrigin,
        );
    }
}
