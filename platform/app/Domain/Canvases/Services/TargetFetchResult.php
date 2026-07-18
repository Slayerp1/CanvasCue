<?php

namespace App\Domain\Canvases\Services;

readonly class TargetFetchResult
{
    public function __construct(
        public SafeWebsiteUrl $finalUrl,
        public int $status,
        public string $body,
        /** @var list<string> */
        public array $visitedUrls,
    ) {}
}
