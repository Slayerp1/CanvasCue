<?php

namespace App\Domain\Canvases\Actions;

use App\Domain\Activity\Actions\RecordActivity;
use App\Models\Canvas;
use App\Models\User;

class UpdateCanvasAccessSettings
{
    public function __construct(private readonly RecordActivity $recordActivity) {}

    public function handle(
        Canvas $canvas,
        User $actor,
        string $guestAccessMode,
        bool $guestCommentingEnabled,
        ?string $password,
        ?\DateTimeInterface $feedbackDeadlineAt
    ): void {
        $data = [
            'guest_access_mode' => $guestAccessMode,
            'guest_commenting_enabled' => $guestCommentingEnabled,
            'feedback_deadline_at' => $feedbackDeadlineAt,
        ];

        if ($password !== null) {
            $data['password_hash'] = $password !== '' ? password_hash($password, PASSWORD_DEFAULT) : null;
        }

        $canvas->update($data);

        $this->recordActivity->handle(
            $canvas->workspace_id,
            $actor,
            $canvas,
            'canvas.access_settings_changed',
            ['canvas_public_id' => $canvas->public_id]
        );
    }
}
