<?php

namespace App\Domain\Canvases\Actions;

use App\Domain\Activity\Actions\RecordActivity;
use App\Models\Canvas;
use App\Models\User;

class ArchiveCanvas
{
    public function __construct(private readonly RecordActivity $recordActivity) {}

    public function handle(Canvas $canvas, User $actor): Canvas
    {
        if ($canvas->archived_at === null) {
            $canvas->forceFill([
                'archived_at' => now(),
                'status' => Canvas::STATUS_ARCHIVED,
            ])->save();

            $this->recordActivity->handle(
                $canvas->workspace_id,
                $actor,
                $canvas,
                'canvas.archived',
                ['canvas_public_id' => $canvas->public_id]
            );
        }

        return $canvas;
    }
}
