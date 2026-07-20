<?php

namespace App\Domain\Canvases\Actions;

use App\Models\Canvas;
use App\Models\CanvasInvitation;
use App\Models\User;
use Illuminate\Support\Str;

class InviteGuestToCanvas
{
    /**
     * @return array{token: string, invitation: CanvasInvitation}
     */
    public function handle(
        Canvas $canvas,
        User $inviter,
        string $email,
        ?string $message,
        \DateTimeInterface $expiresAt
    ): array {
        $token = Str::random(32);

        $invitation = CanvasInvitation::create([
            'canvas_id' => $canvas->id,
            'email' => $email,
            'token_hash' => hash('sha256', $token),
            'message' => $message,
            'invited_by_user_id' => $inviter->id,
            'expires_at' => $expiresAt,
        ]);

        return [
            'token' => $token,
            'invitation' => $invitation,
        ];
    }
}
