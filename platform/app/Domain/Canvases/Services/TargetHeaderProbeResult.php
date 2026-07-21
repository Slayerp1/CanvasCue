<?php

namespace App\Domain\Canvases\Services;

readonly class TargetHeaderProbeResult
{
    /**
     * @param  array<string, array<int, string>>  $headers
     * @param  list<string>  $visitedUrls
     */
    public function __construct(
        public SafeWebsiteUrl $finalUrl,
        public int $status,
        public array $headers,
        public array $visitedUrls,
    ) {}
}
