<?php

namespace App\Domain\Canvases\Actions;

use App\Models\RenderJob;

class MarkRenderJobRunning
{
    public function handle(RenderJob $renderJob): RenderJob
    {
        if ($renderJob->status !== RenderJob::STATUS_QUEUED) {
            throw InvalidRenderJobTransition::for($renderJob, RenderJob::STATUS_RUNNING);
        }

        $renderJob->forceFill([
            'status' => RenderJob::STATUS_RUNNING,
            'attempts' => $renderJob->attempts + 1,
            'error_code' => null,
            'safe_message' => null,
            'started_at' => now(),
            'finished_at' => null,
        ])->save();

        return $renderJob;
    }
}
