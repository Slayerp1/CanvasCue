<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * An operations alert for the configured owner (OPS_ALERT_EMAIL): health status changes and backup
 * failures. Lines are fixed operational text (check names and statuses), never customer data.
 */
class OperationsAlertNotification extends Notification
{
    /** @param list<string> $lines */
    public function __construct(
        public readonly string $subject,
        public readonly array $lines,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)->subject('[CanvasCue '.config('app.env').'] '.$this->subject);
        foreach ($this->lines as $line) {
            $message->line($line);
        }

        return $message->line('Sent by '.config('app.url').' at '.now()->toIso8601String().'.');
    }
}
