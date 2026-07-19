<?php

namespace App\Domain\Canvases\Services;

readonly class ProxyPreviewResult
{
    public function __construct(
        public string $html,
        public string $finalUrl,
    ) {}
}
