<?php

namespace App\Domain\Canvases\Actions;

use App\Domain\Activity\Actions\RecordActivity;
use App\Domain\Notifications\Actions\NotifyCanvasReviewReopenedOwner;
use App\Events\ReviewReopened;
use App\Models\Canvas;
use App\Models\CanvasVersion;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Throwable;

class ReopenCanvasReview
{
    public function __construct(
        private readonly RecordActivity $recordActivity,
        private readonly NotifyCanvasReviewReopenedOwner $notifyCanvasReviewReopenedOwner,
    ) {}

    public function handle(Canvas $canvas, User $actor): void
    {
        abort_unless($actor->can('update', $canvas), 403);

        [$reopenedCanvas, $version] = DB::transaction(function () use ($canvas, $actor): array {
            $lockedCanvas = Canvas::query()->lockForUpdate()->findOrFail($canvas->id);
            abort_unless(
                $lockedCanvas->status === Canvas::STATUS_REVIEW_FINISHED && $lockedCanvas->archived_at === null,
                409,
                'This review is not finished.',
            );

            $version = CanvasVersion::query()
                ->where('canvas_id', $lockedCanvas->id)
                ->orderByDesc('version_number')
                ->lockForUpdate()
                ->firstOrFail();
            abort_unless($version->status === Canvas::STATUS_REVIEW_FINISHED, 409, 'This version is not finished.');

            $version->update([
                'status' => Canvas::STATUS_ACTIVE,
                'review_finished_at' => null,
            ]);
            $lockedCanvas->update([
                'status' => Canvas::STATUS_ACTIVE,
                'review_finished_at' => null,
            ]);

            $reopenedCanvas = $lockedCanvas->refresh();
            $this->recordActivity->handle(
                $reopenedCanvas->workspace_id,
                $actor,
                $reopenedCanvas,
                'review.reopened',
                [
                    'canvas_public_id' => $reopenedCanvas->public_id,
                    'canvas_version_public_id' => $version->public_id,
                ],
            );

            ReviewReopened::dispatch($reopenedCanvas, $actor);

            return [$reopenedCanvas, $version->refresh()];
        });

        try {
            $this->notifyCanvasReviewReopenedOwner->handle($reopenedCanvas, $version, $actor);
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
