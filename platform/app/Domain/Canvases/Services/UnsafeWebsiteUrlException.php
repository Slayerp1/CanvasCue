<?php

namespace App\Domain\Canvases\Services;

use InvalidArgumentException;

class UnsafeWebsiteUrlException extends InvalidArgumentException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct("Unsafe website URL: {$reason}");
    }
}
