<?php

namespace App\Domain\Notifications\Actions;

use App\Models\CommentThread;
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
    public function handle(CommentThread $thread, User $actor, string $eventType, array $properties = [], iterable $additionalRecipients = []): void
    {
        $thread->load('workspace', 'project', 'canvas', 'creator', 'assignee');

        $recipients = new Collection;

        if ($thread->creator && $thread->creator->isNot($actor)) {
            $recipients->push($thread->creator);
        }

        if ($thread->assignee && $thread->assignee->isNot($actor)) {
            $recipients->push($thread->assignee);
        }

        foreach ($additionalRecipients as $recipient) {
            if ($recipient->isNot($actor)) {
                $recipients->push($recipient);
            }
        }

        $recipients = $recipients
            ->unique('id')
            ->filter(fn (User $recipient): bool => $recipient->belongsToWorkspace($thread->workspace))
            ->values();

        if ($recipients->isEmpty()) {
            return;
        }

        Notification::send($recipients, new CommentThreadActivityNotification($thread, $actor, $eventType, $properties));
    }
}
