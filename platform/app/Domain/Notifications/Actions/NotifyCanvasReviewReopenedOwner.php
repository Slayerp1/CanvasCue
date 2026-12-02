<?php

namespace App\Domain\Notifications\Actions;

use App\Models\Canvas;
use App\Models\CanvasVersion;
use App\Models\User;
use App\Notifications\CanvasReviewReopenedNotification;
use Illuminate\Support\Facades\Notification;

class NotifyCanvasReviewReopenedOwner
{
    public function handle(Canvas $canvas, CanvasVersion $version, User $actor): void
    {
        $canvas->loadMissing(['creator', 'project.workspace', 'workspace']);
        $recipient = $canvas->creator;

        if ($version->canvas_id !== $canvas->id
            || $version->workspace_id !== $canvas->workspace_id
            || ! $recipient
            || $recipient->is($actor)
            || ! $recipient->can('view', $canvas)) {
            return;
        }

        $preference = $canvas->userNotifications()
            ->where('user_id', $recipient->id)
            ->value('notification_preference');

        if ($preference !== null && $preference !== 'all') {
            return;
        }

        Notification::send($recipient, new CanvasReviewReopenedNotification($canvas, $version, $actor));
    }
}
