<?php

use App\Models\Asset;
use App\Models\Canvas;
use App\Models\RenderJob;
use Inertia\Testing\AssertableInertia as Assert;

/** Cards tell "preview coming" from "preview failed" (site blocked the screenshot or stayed blank). */
function thumbnailJob(Canvas $canvas, string $status): RenderJob
{
    return RenderJob::factory()->create(['workspace_id' => $canvas->workspace_id, 'canvas_id' => $canvas->id, 'status' => $status]);
}

test('a website whose last screenshot failed reports previewFailed on Home and the project page', function () {
    [$workspace, $project, $canvas, , $owner] = createCommentableCanvas();
    thumbnailJob($canvas, RenderJob::STATUS_SUCCEEDED);
    thumbnailJob($canvas, RenderJob::STATUS_FAILED);

    $this->actingAs($owner)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('projects.0.canvases.0.previewFailed', true));
    $this->actingAs($owner)->get(route('projects.show', $project->public_id))
        ->assertInertia(fn (Assert $page) => $page->where('project.canvases.0.previewFailed', true)
            ->where('project.canvases.0.canvasType', 'website'));
});

test('a queued capture or an existing thumbnail is not a failure', function () {
    [$workspace, $project, $canvas, , $owner] = createCommentableCanvas();
    thumbnailJob($canvas, RenderJob::STATUS_FAILED);
    thumbnailJob($canvas, RenderJob::STATUS_QUEUED);

    $this->actingAs($owner)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('projects.0.canvases.0.previewFailed', false));

    $asset = Asset::query()->create(['workspace_id' => $workspace->id, 'disk' => 'public', 'path' => 'thumbnails/x/y.jpg', 'mime_type' => 'image/jpeg']);
    $canvas->forceFill(['thumbnail_asset_id' => $asset->id])->save();
    thumbnailJob($canvas, RenderJob::STATUS_FAILED);

    $this->actingAs($owner)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('projects.0.canvases.0.previewFailed', false));
});

test('a newer comment screenshot job does not hide the failed thumbnail job', function () {
    [, , $canvas, , $owner] = createCommentableCanvas();
    thumbnailJob($canvas, RenderJob::STATUS_FAILED);
    RenderJob::factory()->create(['workspace_id' => $canvas->workspace_id, 'canvas_id' => $canvas->id, 'type' => RenderJob::TYPE_COMMENT_SCREENSHOT, 'status' => RenderJob::STATUS_SUCCEEDED]);

    expect($canvas->fresh()->load('latestThumbnailJob')->previewFailed())->toBeTrue();
});
