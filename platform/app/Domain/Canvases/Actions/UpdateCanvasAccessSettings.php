<?php

namespace App\Domain\Canvases\Actions;

use App\Domain\Activity\Actions\RecordActivity;
use App\Models\Canvas;
use App\Models\CanvasReminder;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class UpdateCanvasAccessSettings
{
    public function __construct(private readonly RecordActivity $recordActivity) {}

    public function handle(
        Canvas $canvas,
        User $actor,
        string $guestAccessMode,
        bool $guestCommentingEnabled,
        ?string $password,
        ?\DateTimeInterface $feedbackDeadlineAt,
        ?bool $private = null,
    ): void {
        $data = [
            // Private canvases never have guest access, including when a request leaves `private` out on a
            // canvas that is already private (security review 2026-12-02).
            'guest_access_mode' => ($private ?? (bool) $canvas->is_private) ? Canvas::GUEST_ACCESS_DISABLED : $guestAccessMode,
            'guest_commenting_enabled' => $guestCommentingEnabled,
            'feedback_deadline_at' => $feedbackDeadlineAt,
        ];

        if ($private !== null) {
            $data['is_private'] = $private;
        }

        if ($password !== null) {
            $data['password_hash'] = $password !== '' ? password_hash($password, PASSWORD_DEFAULT) : null;
        }

        DB::transaction(function () use ($canvas, $actor, $data, $feedbackDeadlineAt): void {
            $previousDeadline = $canvas->feedback_deadline_at;
            $canvas->update($data);

            $this->recordActivity->handle(
                $canvas->workspace_id,
                $actor,
                $canvas,
                'canvas.access_settings_changed',
                ['canvas_public_id' => $canvas->public_id]
            );

            if (! $previousDeadline?->equalTo($feedbackDeadlineAt) && ! ($previousDeadline === null && $feedbackDeadlineAt === null)) {
                // Reminders belong to a deadline: a new or removed deadline cancels the ones still waiting.
                CanvasReminder::query()->where('canvas_id', $canvas->id)->whereNull('sent_at')->whereNull('cancelled_at')
                    ->update(['cancelled_at' => now()]);

                $this->recordActivity->handle(
                    $canvas->workspace_id,
                    $actor,
                    $canvas,
                    'canvas.feedback_deadline_changed',
                    [
                        'canvas_public_id' => $canvas->public_id,
                        'previous_feedback_deadline_at' => $previousDeadline?->toIso8601String(),
                        'feedback_deadline_at' => $feedbackDeadlineAt?->format(DATE_ATOM),
                    ],
                );
            }
        });
    }
}
