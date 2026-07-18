<?php

namespace App\Domain\Canvases\Actions;

use App\Models\RenderJob;
use Illuminate\Support\Str;

class MarkRenderJobFailed
{
    public function handle(RenderJob $renderJob, string $errorCode, string $safeMessage, bool $retryable = false): RenderJob
    {
        if (! in_array($renderJob->status, [RenderJob::STATUS_QUEUED, RenderJob::STATUS_RUNNING], true)) {
            throw InvalidRenderJobTransition::for($renderJob, RenderJob::STATUS_FAILED);
        }

        $renderJob->forceFill([
            'status' => RenderJob::STATUS_FAILED,
            'result' => null,
            'error_code' => Str::upper(Str::of($errorCode)->replaceMatches('/[^A-Za-z0-9_]/', '_')->toString()),
            'safe_message' => Str::limit(trim($safeMessage), 255, ''),
            'retryable' => $retryable,
            'finished_at' => now(),
        ])->save();

        return $renderJob;
    }
}
