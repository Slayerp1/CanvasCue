<?php

namespace App\Mail;

use App\Models\CanvasInvitation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class CanvasInvitationMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public CanvasInvitation $invitation,
        public string $acceptUrl,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Review '.$this->invitation->canvas->title.' on CanvasCue');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.canvases.invitation');
    }

    public function attachments(): array
    {
        return [];
    }
}
