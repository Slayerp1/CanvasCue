<?php

namespace App\Domain\Canvases\Actions;

use App\Models\Canvas;

class RestoreCanvas
{
    public function handle(Canvas $canvas): Canvas
    {
        if ($canvas->archived_at !== null) {
            $canvas->forceFill([
                'archived_at' => null,
                'status' => Canvas::STATUS_ACTIVE,
            ])->save();
        }

        return $canvas;
    }
}
