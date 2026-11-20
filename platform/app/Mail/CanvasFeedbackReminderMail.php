<?php

namespace App\Mail;

use App\Models\CanvasReminder;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Queue\SerializesModels;

class CanvasFeedbackReminderMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * Create a new message instance.
     */
    /**
     * @param  string|null  $reviewUrl  link the recipient can open (guest link for people outside the workspace)
     * @param  string|null  $unsubscribeUrl  signed opt-out link, only for people outside the workspace
     */
    public function __construct(
        public CanvasReminder $reminder,
        public ?string $reviewUrl = null,
        public ?string $unsubscribeUrl = null,
    ) {}

    /**
     * One-click unsubscribe (RFC 8058) for people outside the workspace.
     */
    public function headers(): Headers
    {
        if ($this->unsubscribeUrl === null) {
            return new Headers;
        }

        return new Headers(text: [
            'List-Unsubscribe' => '<'.$this->unsubscribeUrl.'>',
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ]);
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Reminder: Feedback requested on '.$this->reminder->canvas->title,
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            view: 'emails.canvas_reminder',
        );
    }

    /**
     * Get the attachments for the message.
     *
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        return [];
    }
}
