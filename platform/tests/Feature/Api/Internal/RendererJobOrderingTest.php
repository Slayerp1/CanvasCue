<?php

use App\Models\Canvas;
use App\Models\RenderJob;
use App\Models\Workspace;

beforeEach(fn () => config(['services.renderer.token' => 'order-token']));

function orderedJob(Canvas $canvas, string $type, string $availableAt): RenderJob
{
    return RenderJob::query()->create([
        'workspace_id' => $canvas->workspace_id,
        'canvas_id' => $canvas->id,
        'type' => $type,
        'target_url' => 'https://example.com/',
        'status' => RenderJob::STATUS_QUEUED,
        'available_at' => $availableAt,
    ]);
}

function nextJobId($test): ?string
{
    return $test->getJson('/api/internal/renderer/jobs/next', ['X-Renderer-Token' => 'order-token'])->json('job_id');
}

test('the renderer gets website checks first, then the oldest ready job, and never a delayed retry', function () {
    $canvas = Canvas::factory()->create(['workspace_id' => Workspace::factory()->create()->id]);

    $oldScreenshot = orderedJob($canvas, RenderJob::TYPE_COMMENT_SCREENSHOT, now()->subMinutes(10)->toDateTimeString());
    $newScreenshot = orderedJob($canvas, RenderJob::TYPE_COMMENT_SCREENSHOT, now()->subMinute()->toDateTimeString());
    $thumbnail = orderedJob($canvas, RenderJob::TYPE_THUMBNAIL, now()->subSeconds(5)->toDateTimeString());
    $delayedRetry = orderedJob($canvas, RenderJob::TYPE_THUMBNAIL, now()->addMinutes(5)->toDateTimeString());

    expect(nextJobId($this))->toBe($thumbnail->public_id)
        ->and(nextJobId($this))->toBe($oldScreenshot->public_id)
        ->and(nextJobId($this))->toBe($newScreenshot->public_id);

    $this->getJson('/api/internal/renderer/jobs/next', ['X-Renderer-Token' => 'order-token'])->assertNoContent();
    expect($delayedRetry->fresh()->status)->toBe(RenderJob::STATUS_QUEUED);
});
