<?php

namespace App\Domain\Canvases\Actions;

use App\Models\RenderJob;
use Illuminate\Support\Carbon;

class ScheduleRenderJobRetry
{
    public function handle(RenderJob $renderJob, ?Carbon $availableAt = null, int $maxAttempts = 3): RenderJob
    {
        if (
            $renderJob->status !== RenderJob::STATUS_FAILED
            || ! $renderJob->retryable
            || $renderJob->attempts >= $maxAttempts
        ) {
            throw InvalidRenderJobTransition::for($renderJob, RenderJob::STATUS_QUEUED);
        }

        $renderJob->forceFill([
            'status' => RenderJob::STATUS_QUEUED,
            'result' => null,
            'available_at' => $availableAt ?? $this->backoffAvailableAt($renderJob->attempts),
            'started_at' => null,
            'finished_at' => null,
        ])->save();

        return $renderJob;
    }

    private function backoffAvailableAt(int $attempts): Carbon
    {
        $delayMinutes = match ($attempts) {
            0, 1 => 1,
            2 => 5,
            default => 15,
        };

        return now()->addMinutes($delayMinutes);
    }
}
