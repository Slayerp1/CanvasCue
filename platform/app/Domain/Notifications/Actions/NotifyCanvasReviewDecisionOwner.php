<?php

namespace App\Domain\Notifications\Actions;

use App\Models\CanvasReviewDecision;
use App\Models\GuestIdentity;
use App\Models\User;
use App\Notifications\CanvasReviewDecisionNotification;
use Illuminate\Support\Facades\Notification;

class NotifyCanvasReviewDecisionOwner
{
    public function handle(CanvasReviewDecision $decision, User|GuestIdentity $actor): void
    {
        $decision->loadMissing([
            'canvas.creator',
            'canvas.project.workspace',
            'canvas.workspace',
            'canvasVersion',
        ]);

        $canvas = $decision->canvas;
        $recipient = $canvas?->creator;

        if (! $canvas
            || $decision->workspace_id !== $canvas->workspace_id
            || $decision->canvasVersion?->canvas_id !== $canvas->id
            || ! $recipient
            || ($actor instanceof User && $recipient->is($actor))) {
            return;
        }

        if (! $recipient->can('view', $canvas)) {
            return;
        }

        $preference = $canvas->userNotifications()
            ->where('user_id', $recipient->id)
            ->value('notification_preference');

        if ($preference !== null && $preference !== 'all') {
            return;
        }

        Notification::send($recipient, new CanvasReviewDecisionNotification($decision, $actor));
    }
}
