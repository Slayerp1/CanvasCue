<?php

namespace App\Notifications;

use App\Domain\Notifications\Enums\EmailDeliveryMode;
use App\Domain\Notifications\Services\ResolveEmailDeliveryPreference;
use App\Models\Canvas;
use App\Models\CanvasVersion;
use App\Models\User;
use App\Support\MailText;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CanvasReviewReopenedNotification extends Notification implements ShouldBroadcastNow
{
    use Queueable;

    public function __construct(
        private readonly Canvas $canvas,
        private readonly CanvasVersion $version,
        private readonly User $actor,
    ) {}

    /** @return array<int, string> */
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
        return (new MailMessage)
            ->subject('Canvas review reopened')
            ->greeting('Hello '.MailText::plain($notifiable->name).',')
            ->line(MailText::plain($this->actor->name).' reopened the canvas review.')
            ->action('Open canvas review', route('canvases.review', $this->canvas->public_id));
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'workspace_public_id' => $this->canvas->workspace?->public_id,
            'project_public_id' => $this->canvas->project?->public_id,
            'canvas_public_id' => $this->canvas->public_id,
            'actor_public_id' => $this->actor->public_id,
            'actor_name' => $this->actor->name,
            'event_type' => 'review.reopened',
            'label' => 'Canvas review reopened',
            'properties' => [
                'canvas_version_public_id' => $this->version->public_id,
            ],
        ];
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage($this->toArray($notifiable));
    }
}
