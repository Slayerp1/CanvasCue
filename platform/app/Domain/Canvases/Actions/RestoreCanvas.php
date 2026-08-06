<?php

namespace App\Domain\Canvases\Actions;

use App\Domain\Activity\Actions\RecordActivity;
use App\Models\Canvas;
use App\Models\User;

class RestoreCanvas
{
    public function __construct(private readonly RecordActivity $recordActivity) {}

    public function handle(Canvas $canvas, User $actor): Canvas
    {
        if ($canvas->archived_at !== null) {
            $canvas->forceFill([
                'archived_at' => null,
                'status' => Canvas::STATUS_ACTIVE,
            ])->save();

            $this->recordActivity->handle(
                $canvas->workspace_id,
                $actor,
                $canvas,
                'canvas.restored',
                ['canvas_public_id' => $canvas->public_id]
            );
        }

        return $canvas;
    }
}
