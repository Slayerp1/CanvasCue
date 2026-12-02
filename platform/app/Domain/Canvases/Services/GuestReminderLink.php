<?php

namespace App\Domain\Canvases\Services;

use App\Models\Canvas;
use App\Models\CanvasInvitation;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * A working "Leave feedback" link for a reminder or nudge sent to someone outside the workspace.
 * Raw invitation tokens are never stored, so each reminder rotates a dedicated reminder token on the
 * person's invitation (creating one if the owner reminds a new address). The original invitation
 * link keeps working. Returns null when the canvas has guest access turned off.
 */
class GuestReminderLink
{
    public const MIN_VALID_DAYS = 7;

    public function forEmail(Canvas $canvas, string $email, User $sender): ?string
    {
        if ($canvas->guest_access_mode === Canvas::GUEST_ACCESS_DISABLED || $canvas->is_private) {
            return null;
        }

        $email = Str::lower(trim($email));

        // Someone whose latest invitation was revoked must not get a working link back through a
        // reminder or the nudge button (security review 2026-12-02).
        $latest = CanvasInvitation::query()
            ->where('canvas_id', $canvas->id)
            ->whereRaw('lower(email) = ?', [$email])
            ->latest('id')
            ->first();
        if ($latest?->revoked_at !== null) {
            return null;
        }

        $invitation = CanvasInvitation::query()
            ->where('canvas_id', $canvas->id)
            ->whereRaw('lower(email) = ?', [$email])
            ->whereNull('revoked_at')
            ->latest('id')
            ->first();

        $token = Str::random(40);
        $minimumExpiry = now()->addDays(self::MIN_VALID_DAYS);

        if ($invitation === null) {
            $invitation = CanvasInvitation::query()->create([
                'canvas_id' => $canvas->id,
                'email' => $email,
                // Unusable placeholder: this invitation only ever opens through reminder links.
                'token_hash' => hash('sha256', Str::random(64)),
                'reminder_token_hash' => hash('sha256', $token),
                'invited_by_user_id' => $sender->id,
                'expires_at' => $minimumExpiry,
            ]);
        } else {
            $invitation->forceFill([
                'reminder_token_hash' => hash('sha256', $token),
                'expires_at' => $invitation->expires_at !== null && $invitation->expires_at->greaterThan($minimumExpiry) ? $invitation->expires_at : $minimumExpiry,
            ])->save();
        }

        return route('guest.canvases.show', $token);
    }
}
