<?php

namespace App\Domain\Canvases\Actions;

use App\Models\Canvas;
use App\Models\User;

class FinishCanvasReview
{
    public function handle(Canvas $canvas, User $actor): void
    {
        $canvas->update([
            'status' => Canvas::STATUS_REVIEW_FINISHED,
            'review_finished_at' => now(),
        ]);
    }
}
