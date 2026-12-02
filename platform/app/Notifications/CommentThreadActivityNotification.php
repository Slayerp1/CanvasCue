<?php

namespace App\Notifications;

use App\Domain\Notifications\Enums\EmailDeliveryMode;
use App\Domain\Notifications\Services\ResolveEmailDeliveryPreference;
use App\Models\CommentThread;
use App\Models\GuestIdentity;
use App\Models\User;
use App\Support\MailText;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CommentThreadActivityNotification extends Notification implements ShouldBroadcastNow
{
    use Queueable;

    /**
     * @param  array<string, mixed>  $properties
     */
    public function __construct(
        private readonly CommentThread $thread,
        private readonly User|GuestIdentity $actor,
        private readonly string $eventType,
        private readonly array $properties = [],
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        $channels = ['database'];

        if ($notifiable instanceof User
            && app(ResolveEmailDeliveryPreference::class)->mode($notifiable) === EmailDeliveryMode::Immediate) {
            $channels[] = 'mail';
        }

        $channels[] = 'broadcast';

        return $channels;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $actorName = $this->actor instanceof User ? $this->actor->name : $this->actor->display_name;

        return (new MailMessage)
            ->subject($this->labelFor($this->eventType))
            ->greeting('Hello '.MailText::plain($notifiable->name).',')
            ->line(MailText::plain($actorName).' added activity to a canvas comment thread.')
            ->action('Open comment thread', route('canvases.review', [
                'canvas' => $this->thread->canvas->public_id,
                'thread' => $this->thread->public_id,
            ]));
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
            'actor_name' => $this->actor instanceof User ? $this->actor->name : $this->actor->display_name,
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
            'comment_thread.created' => 'New comment thread on a canvas',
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
