<?php

namespace App\Domain\Notifications\Actions;

use App\Models\CommentThread;
use App\Models\User;
use App\Notifications\CommentThreadActivityNotification;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\Notification;

class NotifyCommentThreadParticipants
{
    /**
     * @param  array<string, mixed>  $properties
     */
    public function handle(CommentThread $thread, User $actor, string $eventType, array $properties = []): void
    {
        $thread->load('workspace', 'project', 'canvas', 'creator', 'assignee');

        $recipients = new EloquentCollection;

        if ($thread->creator && $thread->creator->isNot($actor)) {
            $recipients->push($thread->creator);
        }

        if ($thread->assignee && $thread->assignee->isNot($actor)) {
            $recipients->push($thread->assignee);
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
