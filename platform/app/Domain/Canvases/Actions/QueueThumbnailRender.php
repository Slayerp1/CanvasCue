<?php

namespace App\Domain\Canvases\Actions;

use App\Models\Canvas;
use App\Models\RenderJob;

class QueueThumbnailRender
{
    public function handle(Canvas $canvas): RenderJob
    {
        return RenderJob::create([
            'workspace_id' => $canvas->workspace_id,
            'canvas_id' => $canvas->id,
            'type' => RenderJob::TYPE_THUMBNAIL,
            'status' => RenderJob::STATUS_QUEUED,
            'target_url' => $canvas->normalized_url,
            'payload' => $this->payload($canvas),
            'retryable' => true,
            'attempts' => 0,
            'available_at' => now(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Canvas $canvas): array
    {
        return [
            'job_schema_version' => 1,
            'workspace_id' => $canvas->workspace->public_id,
            'canvas_id' => $canvas->public_id,
            'type' => RenderJob::TYPE_THUMBNAIL,
            'url' => $canvas->normalized_url,
            'viewport' => [
                'width' => 1440,
                'height' => 1200,
                'device_scale_factor' => 1,
            ],
            'timeout_ms' => 30000,
        ];
    }
}
