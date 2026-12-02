<?php

namespace App\Domain\Canvases\Enums;

enum ReviewAudience
{
    case Team;
    case Guest;

    public function isGuest(): bool
    {
        return $this === self::Guest;
    }
}
