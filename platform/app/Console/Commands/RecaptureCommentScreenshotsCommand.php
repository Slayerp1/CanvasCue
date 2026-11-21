<?php

namespace App\Console\Commands;

use App\Domain\Comments\Actions\QueueCommentScreenshot;
use App\Models\Canvas;
use App\Models\CommentThread;
use App\Models\RenderJob;
use Illuminate\Console\Command;

/**
 * Queues new "Comment left on" screenshots for comments that already have one, for example after
 * the renderer started capturing the whole page instead of a crop around the pin. Each new
 * screenshot replaces the old one when the renderer finishes.
 */
class RecaptureCommentScreenshotsCommand extends Command
{
    protected $signature = 'canvascue:recapture-comment-screenshots
        {canvas? : Public id of one canvas; leave out to use --all}
        {--all : Every canvas}';

    protected $description = 'Retake the screenshots of existing comments';

    public function handle(QueueCommentScreenshot $queue): int
    {
        $canvasId = $this->argument('canvas');
        if ($canvasId === null && ! $this->option('all')) {
            $this->error('Give a canvas public id, or --all.');

            return self::INVALID;
        }

        $threads = CommentThread::query()->whereNotNull('screenshot_asset_id');
        if ($canvasId !== null) {
            $canvas = Canvas::query()->where('public_id', $canvasId)->first();
            if ($canvas === null) {
                $this->error('No canvas with that id.');

                return self::FAILURE;
            }
            $threads->where('canvas_id', $canvas->id);
        }

        $queued = 0;
        $skipped = 0;
        $threads->with('canvas')->chunkById(100, function ($chunk) use ($queue, &$queued, &$skipped): void {
            foreach ($chunk as $thread) {
                $pending = RenderJob::query()
                    ->where('comment_thread_id', $thread->id)
                    ->whereIn('status', [RenderJob::STATUS_QUEUED, RenderJob::STATUS_RUNNING])
                    ->exists();

                if (! $pending && $queue->handle($thread) !== null) {
                    $queued++;
                } else {
                    $skipped++;
                }
            }
        });

        $this->info("Queued {$queued} screenshots; skipped {$skipped} (already queued, or the page can't be captured).");

        return self::SUCCESS;
    }
}
