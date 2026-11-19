<?php

namespace App\Domain\Notifications\Actions;

use App\Models\CommentThread;
use App\Models\GuestIdentity;
use App\Models\User;
use App\Notifications\CommentThreadActivityNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

class NotifyCommentThreadParticipants
{
    /**
     * @param  array<string, mixed>  $properties
     */
    /**
     * @param  iterable<int, User>  $additionalRecipients
     * @param  array<string, mixed>  $properties
     */
    public function handle(CommentThread $thread, User|GuestIdentity $actor, string $eventType, array $properties = [], iterable $additionalRecipients = []): void
    {
        $thread->load('workspace', 'project', 'canvas.creator', 'creator', 'assignee');

        if (! $thread->canvas
            || $thread->workspace_id !== $thread->canvas->workspace_id
            || $thread->project_id !== $thread->canvas->project_id
            || ($actor instanceof GuestIdentity && $actor->canvas_id !== $thread->canvas_id)) {
            return;
        }

        $recipients = new Collection;

        if ($thread->creator && (! $actor instanceof User || $thread->creator->isNot($actor))) {
            $recipients->push($thread->creator);
        }

        if ($thread->assignee && (! $actor instanceof User || $thread->assignee->isNot($actor))) {
            $recipients->push($thread->assignee);
        }

        if ($actor instanceof GuestIdentity && $thread->canvas?->creator) {
            $recipients->push($thread->canvas->creator);
        }

        foreach ($additionalRecipients as $recipient) {
            if (! $actor instanceof User || $recipient->isNot($actor)) {
                $recipients->push($recipient);
            }
        }

        $recipients = $recipients
            ->unique('id')
            ->filter(fn (User $recipient): bool => $thread->canvas !== null && $recipient->can('view', $thread->canvas))
            ->filter(function (User $recipient) use ($thread, $eventType): bool {
                $preference = $thread->canvas?->userNotifications()
                    ->where('user_id', $recipient->id)
                    ->value('notification_preference');

                if ($preference === null || $preference === 'all') {
                    return true;
                }

                return $preference === 'replies' && $eventType === 'comment.created';
            })
            ->values();

        if ($recipients->isEmpty()) {
            return;
        }

        Notification::send($recipients, new CommentThreadActivityNotification($thread, $actor, $eventType, $properties));
    }
}
