<?php

namespace App\Domain\Canvases\Services;

use RuntimeException;

class QuotaExceeded extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('The workspace canvas limit has been reached.');
    }
}
