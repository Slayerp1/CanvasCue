<?php

namespace App\Jobs;

use App\Mail\CanvasFeedbackReminderMail;
use App\Models\CanvasReminder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

class SendCanvasReminderJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public CanvasReminder $reminder
    ) {}

    public function handle(): void
    {
        // Don't send if already sent
        if ($this->reminder->sent_at !== null) {
            return;
        }

        Mail::to($this->reminder->email)->send(new CanvasFeedbackReminderMail($this->reminder));

        $this->reminder->update([
            'sent_at' => now(),
        ]);
    }
}
