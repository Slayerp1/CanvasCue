<?php

namespace App\Domain\Canvases\Actions;

use App\Models\CanvasInvitation;
use App\Models\User;

class RevokeCanvasInvitation
{
    public function handle(CanvasInvitation $invitation, User $actor): void
    {
        $invitation->update([
            'revoked_at' => now(),
        ]);
    }
}
