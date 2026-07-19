<?php

namespace App\Notifications;

use App\Models\CommentThread;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Notification;

class CommentThreadActivityNotification extends Notification implements ShouldBroadcastNow
{
    use Queueable;

    /**
     * @param  array<string, mixed>  $properties
     */
    public function __construct(
        private readonly CommentThread $thread,
        private readonly User $actor,
        private readonly string $eventType,
        private readonly array $properties = [],
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'broadcast'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'workspace_public_id' => $this->thread->workspace?->public_id,
            'project_public_id' => $this->thread->project?->public_id,
            'canvas_public_id' => $this->thread->canvas?->public_id,
            'thread_public_id' => $this->thread->public_id,
            'actor_public_id' => $this->actor->public_id,
            'actor_name' => $this->actor->name,
            'event_type' => $this->eventType,
            'label' => $this->labelFor($this->eventType),
            'properties' => $this->safeProperties(),
        ];
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage($this->toArray($notifiable));
    }

    private function labelFor(string $eventType): string
    {
        return match ($eventType) {
            'comment.mentioned' => 'You were mentioned in a comment',
            'comment.created' => 'New reply on a comment thread',
            'comment_thread.status_updated' => 'Comment thread status updated',
            'comment_thread.triage_updated' => 'Comment thread assignment or priority updated',
            default => 'Comment thread activity',
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function safeProperties(): array
    {
        $allowedKeys = [
            'comment_public_id',
            'previous_status',
            'status',
            'previous_assignee_public_id',
            'assignee_public_id',
            'previous_priority',
            'priority',
        ];

        return collect($this->properties)
            ->only($allowedKeys)
            ->all();
    }
}
