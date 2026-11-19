<?php

namespace App\Domain\Canvases\Actions;

use App\Domain\Activity\Actions\RecordActivity;
use App\Models\CanvasInvitation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class RevokeCanvasInvitation
{
    public function __construct(private readonly RecordActivity $recordActivity) {}

    public function handle(CanvasInvitation $invitation, User $actor): void
    {
        DB::transaction(function () use ($invitation, $actor): void {
            $lockedInvitation = CanvasInvitation::query()
                ->with('canvas')
                ->lockForUpdate()
                ->findOrFail($invitation->getKey());

            if ($lockedInvitation->revoked_at !== null) {
                return;
            }

            $lockedInvitation->forceFill(['revoked_at' => now()])->save();
            $this->recordActivity->handle(
                $lockedInvitation->canvas->workspace_id,
                $actor,
                $lockedInvitation,
                'canvas.invitation_revoked',
                [
                    'canvas_public_id' => $lockedInvitation->canvas->public_id,
                    'invitation_public_id' => $lockedInvitation->public_id,
                ],
            );
        });
    }
}
