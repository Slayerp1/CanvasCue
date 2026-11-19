<?php

namespace App\Domain\Canvases\Actions;

use App\Models\Canvas;
use App\Models\CanvasView;
use App\Models\GuestIdentity;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Records that a member or guest opened a canvas. Writes at most once every 5 minutes per viewer.
 */
class RecordCanvasView
{
    public function handle(Canvas $canvas, User|GuestIdentity|null $viewer): void
    {
        if ($viewer === null) {
            return;
        }

        $key = $viewer instanceof User ? ['user_id' => $viewer->id] : ['guest_identity_id' => $viewer->id];
        $view = CanvasView::query()->where('canvas_id', $canvas->id)->where($key)->first();

        if ($view === null) {
            try {
                CanvasView::query()->create(['canvas_id' => $canvas->id, ...$key, 'last_viewed_at' => now(), 'view_count' => 1]);
            } catch (UniqueConstraintViolationException) {
                // A parallel request recorded it first.
            }

            return;
        }

        if ($view->last_viewed_at->lt(now()->subMinutes(5))) {
            $view->forceFill(['last_viewed_at' => now(), 'view_count' => $view->view_count + 1])->save();
        }
    }
}
