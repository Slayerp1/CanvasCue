<?php

namespace App\Domain\Canvases\Services;

readonly class SafeWebsiteUrl
{
    public function __construct(
        public string $original,
        public string $normalized,
        public string $scheme,
        public string $host,
        public int $port,
        /** @var list<string> */
        public array $resolvedIps,
    ) {}
}
