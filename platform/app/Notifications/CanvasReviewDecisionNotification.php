<?php

namespace App\Notifications;

use App\Domain\Canvases\Enums\ReviewDecisionOutcome;
use App\Domain\Notifications\Enums\EmailDeliveryMode;
use App\Domain\Notifications\Services\ResolveEmailDeliveryPreference;
use App\Models\CanvasReviewDecision;
use App\Models\GuestIdentity;
use App\Models\User;
use App\Support\MailText;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CanvasReviewDecisionNotification extends Notification implements ShouldBroadcastNow
{
    use Queueable;

    public function __construct(
        private readonly CanvasReviewDecision $decision,
        private readonly User|GuestIdentity $actor,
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
        $approved = $this->decision->outcome === ReviewDecisionOutcome::Approved;

        return (new MailMessage)
            ->subject($approved ? 'Canvas review approved' : 'Changes requested on canvas review')
            ->greeting('Hello '.MailText::plain($notifiable->name).',')
            ->line(MailText::plain($this->actor instanceof User ? $this->actor->name : $this->actor->display_name)
                .($approved ? ' approved the canvas review.' : ' requested changes on the canvas review.'))
            ->action('Open canvas review', route('canvases.review', $this->decision->canvas->public_id));
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        $canvas = $this->decision->canvas;
        $outcome = $this->decision->outcome;

        return [
            'workspace_public_id' => $canvas?->workspace?->public_id,
            'project_public_id' => $canvas?->project?->public_id,
            'canvas_public_id' => $canvas?->public_id,
            'decision_public_id' => $this->decision->public_id,
            'actor_public_id' => $this->actor->public_id,
            'actor_name' => $this->actor instanceof User ? $this->actor->name : $this->actor->display_name,
            'event_type' => $this->eventType($outcome),
            'label' => $outcome === ReviewDecisionOutcome::Approved
                ? 'Canvas review approved'
                : 'Changes requested on canvas review',
            'properties' => [
                'canvas_version_public_id' => $this->decision->canvasVersion?->public_id,
                'outcome' => $outcome->value,
            ],
        ];
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage($this->toArray($notifiable));
    }

    private function eventType(ReviewDecisionOutcome $outcome): string
    {
        return $outcome === ReviewDecisionOutcome::Approved
            ? 'review.approved'
            : 'review.changes_requested';
    }
}
