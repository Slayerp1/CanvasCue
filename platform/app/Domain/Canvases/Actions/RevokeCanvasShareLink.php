<?php

namespace App\Domain\Canvases\Actions;

use App\Models\CanvasShareLink;
use App\Models\User;

class RevokeCanvasShareLink
{
    public function handle(CanvasShareLink $link, User $actor): void
    {
        $link->update([
            'revoked_at' => now(),
        ]);
    }
}
