<?php

namespace App\Domain\Canvases\Actions;

use App\Models\Canvas;

class ArchiveCanvas
{
    public function handle(Canvas $canvas): Canvas
    {
        if ($canvas->archived_at === null) {
            $canvas->forceFill([
                'archived_at' => now(),
                'status' => Canvas::STATUS_ARCHIVED,
            ])->save();
        }

        return $canvas;
    }
}
