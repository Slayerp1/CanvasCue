<?php

namespace App\Domain\Canvases\Actions;

use App\Domain\Activity\Actions\RecordActivity;
use App\Mail\CanvasInvitationMail;
use App\Models\Canvas;
use App\Models\CanvasInvitation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class InviteGuestToCanvas
{
    public function __construct(private readonly RecordActivity $recordActivity) {}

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

        $invitation = DB::transaction(function () use ($canvas, $inviter, $email, $message, $expiresAt, $token): CanvasInvitation {
            $invitation = CanvasInvitation::create([
                'canvas_id' => $canvas->id,
                'email' => $email,
                'token_hash' => hash('sha256', $token),
                'message' => $message,
                'invited_by_user_id' => $inviter->id,
                'expires_at' => $expiresAt,
            ]);

            $this->recordActivity->handle(
                $canvas->workspace_id,
                $inviter,
                $invitation,
                'canvas.invitation_sent',
                [
                    'canvas_public_id' => $canvas->public_id,
                    'invitation_public_id' => $invitation->public_id,
                ],
            );

            return $invitation;
        });

        $invitation->loadMissing(['canvas', 'inviter']);
        Mail::to($invitation->email)->queue(
            (new CanvasInvitationMail(
                $invitation,
                route('guest.canvases.show', $token),
            ))->afterCommit(),
        );

        return [
            'token' => $token,
            'invitation' => $invitation,
        ];
    }
}
