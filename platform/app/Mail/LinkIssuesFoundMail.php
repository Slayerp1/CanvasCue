<?php

namespace App\Mail;

use App\Models\Canvas;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Sent to a canvas owner when an automatic scan finds newly broken links. No URLs in the subject. */
class LinkIssuesFoundMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Canvas $canvas, public int $issueCount) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->issueCount.' broken '.($this->issueCount === 1 ? 'link' : 'links').' found on '.$this->canvas->title);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.link_issues_found');
    }
}
