<?php

namespace App\Domain\Canvases\Services;

readonly class TargetFetchResult
{
    public function __construct(
        public SafeWebsiteUrl $finalUrl,
        public int $status,
        public string $body,
        /** @var array<string, array<int, string>> */
        public array $headers,
        /** @var list<string> */
        public array $visitedUrls,
    ) {}
}
