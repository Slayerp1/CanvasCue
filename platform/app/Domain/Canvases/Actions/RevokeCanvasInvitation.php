<?php

namespace App\Domain\Canvases\Actions;

use App\Domain\Activity\Actions\RecordActivity;
use App\Models\CanvasInvitation;
use App\Models\CanvasReminder;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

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
            // Pending reminders for this person must not mail them a fresh link (security review 2026-12-02).
            if ($lockedInvitation->email !== null) {
                CanvasReminder::query()
                    ->where('canvas_id', $lockedInvitation->canvas_id)
                    ->whereRaw('lower(email) = ?', [Str::lower($lockedInvitation->email)])
                    ->whereNull('sent_at')
                    ->whereNull('cancelled_at')
                    ->update(['cancelled_at' => now()]);
            }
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
