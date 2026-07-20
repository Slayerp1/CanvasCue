<?php

namespace App\Domain\Canvases\Actions;

use App\Models\Canvas;
use App\Models\User;

class ReopenCanvasReview
{
    public function handle(Canvas $canvas, User $actor): void
    {
        $canvas->update([
            'status' => Canvas::STATUS_ACTIVE,
            'review_finished_at' => null,
        ]);
    }
}
