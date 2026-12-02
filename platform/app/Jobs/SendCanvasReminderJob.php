<?php

namespace App\Jobs;

use App\Domain\Canvases\Services\ClientEmailPreferences;
use App\Domain\Canvases\Services\GuestReminderLink;
use App\Domain\Notifications\Enums\EmailDeliveryMode;
use App\Domain\Notifications\Services\NotificationDeliveryTelemetry;
use App\Domain\Notifications\Services\ResolveEmailDeliveryPreference;
use App\Mail\CanvasFeedbackReminderMail;
use App\Models\Canvas;
use App\Models\CanvasReminder;
use App\Models\User;
use App\Notifications\CanvasDeadlineReminderNotification;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Throwable;

class SendCanvasReminderJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 3600;

    public function __construct(
        public CanvasReminder $reminder
    ) {}

    public function uniqueId(): string
    {
        return (string) $this->reminder->getKey();
    }

    /** @return array<int, WithoutOverlapping> */
    public function middleware(): array
    {
        return [(new WithoutOverlapping('canvas-reminder-'.$this->reminder->getKey()))->expireAfter(900)];
    }

    public function handle(
        ?ResolveEmailDeliveryPreference $preferences = null,
        ?NotificationDeliveryTelemetry $telemetry = null,
    ): void {
        $preferences ??= app(ResolveEmailDeliveryPreference::class);
        $telemetry ??= app(NotificationDeliveryTelemetry::class);
        $reminder = CanvasReminder::query()
            ->with(['canvas.creator', 'canvas.workspace', 'canvas.project.workspace', 'creator'])
            ->find($this->reminder->getKey());

        if (! $reminder || $reminder->sent_at !== null || $reminder->cancelled_at !== null) {
            return;
        }

        $canvas = $reminder->canvas;
        $creator = $reminder->creator;
        if (! $canvas
            || ! $creator
            || $canvas->archived_at !== null
            || $canvas->status === Canvas::STATUS_REVIEW_FINISHED
            || $canvas->feedback_deadline_at?->isPast()
            || ! $creator->can('update', $canvas)) {
            $reminder->forceFill(['cancelled_at' => now()])->save();
            $telemetry->cancelled('deadline_reminder', $this->identifiers($reminder), 'canvas_or_creator_ineligible');

            return;
        }

        $recipient = User::query()->where('email', strtolower($reminder->email))->first();

        if ($recipient && $recipient->can('view', $canvas)) {
            if ($preferences->mode($recipient) === EmailDeliveryMode::Muted) {
                $reminder->forceFill(['cancelled_at' => now()])->save();
                $telemetry->cancelled('deadline_reminder', $this->identifiers($reminder, 'registered_user'), 'recipient_muted');

                return;
            }

            Notification::send($recipient, new CanvasDeadlineReminderNotification($reminder));
        } else {
            if ($preferences->mode($creator, forClients: true) === EmailDeliveryMode::Muted) {
                $reminder->forceFill(['cancelled_at' => now()])->save();
                $telemetry->cancelled('deadline_reminder', $this->identifiers($reminder, 'external_guest'), 'client_email_muted');

                return;
            }

            // The canvas owner switched client emails off, or this person unsubscribed.
            $clientEmails = app(ClientEmailPreferences::class);
            if (($blocked = $clientEmails->blockReason($canvas, $reminder->email)) !== null) {
                $reminder->forceFill(['cancelled_at' => now()])->save();
                $telemetry->cancelled('deadline_reminder', $this->identifiers($reminder, 'external_guest'), $blocked);

                return;
            }

            // Outside the workspace: a guest link that works (null when guest access is off).
            $reviewUrl = app(GuestReminderLink::class)->forEmail($canvas, $reminder->email, $creator);
            if ($reviewUrl === null) {
                $reminder->forceFill(['cancelled_at' => now()])->save();
                $telemetry->cancelled('deadline_reminder', $this->identifiers($reminder, 'external_guest'), 'guest_access_disabled');

                return;
            }

            Mail::to($reminder->email)->send(new CanvasFeedbackReminderMail(
                $reminder,
                $reviewUrl,
                $clientEmails->unsubscribeUrl($canvas, $reminder->email),
            ));
        }

        $reminder->update([
            'sent_at' => now(),
        ]);
        $telemetry->succeeded(
            'deadline_reminder',
            $this->identifiers($reminder, $recipient ? 'registered_user' : 'external_guest'),
        );
    }

    public function failed(Throwable $exception): void
    {
        $reminder = CanvasReminder::query()->with('canvas')->find($this->reminder->getKey());
        app(NotificationDeliveryTelemetry::class)->failed(
            'deadline_reminder',
            $reminder ? $this->identifiers($reminder) : [],
            $exception,
        );
    }

    /** @return array<string, string|null> */
    private function identifiers(CanvasReminder $reminder, ?string $recipientType = null): array
    {
        return [
            'canvas_public_id' => $reminder->canvas?->public_id,
            'reminder_public_id' => $reminder->public_id,
            'recipient_type' => $recipientType,
        ];
    }
}
