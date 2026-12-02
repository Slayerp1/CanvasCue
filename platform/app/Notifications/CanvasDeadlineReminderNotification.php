<?php

namespace App\Notifications;

use App\Domain\Notifications\Enums\EmailDeliveryMode;
use App\Domain\Notifications\Services\ResolveEmailDeliveryPreference;
use App\Models\CanvasReminder;
use App\Models\User;
use App\Support\MailText;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CanvasDeadlineReminderNotification extends Notification
{
    use Queueable;

    public function __construct(private readonly CanvasReminder $reminder) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        $channels = ['database'];

        if ($notifiable instanceof User
            && app(ResolveEmailDeliveryPreference::class)->mode($notifiable) === EmailDeliveryMode::Immediate) {
            $channels[] = 'mail';
        }

        return $channels;
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        $canvas = $this->reminder->canvas;

        return [
            'workspace_public_id' => $canvas?->workspace?->public_id,
            'project_public_id' => $canvas?->project?->public_id,
            'canvas_public_id' => $canvas?->public_id,
            'event_type' => 'deadline.reminder',
            'label' => 'Canvas feedback deadline reminder',
            'properties' => [
                'feedback_deadline_at' => $canvas?->feedback_deadline_at?->toISOString(),
            ],
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Canvas feedback deadline reminder')
            ->greeting('Hello '.MailText::plain($notifiable->name).',')
            ->line('A canvas feedback deadline is approaching.')
            ->action('Open canvas review', route('canvases.review', $this->reminder->canvas->public_id));
    }
}
