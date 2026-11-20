<?php

use App\Domain\Canvases\Actions\QueueThumbnailRender;
use App\Models\Canvas;
use App\Models\Project;
use App\Models\RenderJob;
use App\Models\User;
use App\Models\Workspace;

test('thumbnail render job contract is queued for a canvas', function () {
    $workspace = Workspace::factory()->create();
    $user = User::factory()->create();
    $project = Project::factory()->create([
        'workspace_id' => $workspace->id,
        'created_by_user_id' => $user->id,
    ]);
    $canvas = Canvas::factory()->create([
        'workspace_id' => $workspace->id,
        'project_id' => $project->id,
        'created_by_user_id' => $user->id,
        'normalized_url' => 'https://example.com/review',
    ]);

    $renderJob = app(QueueThumbnailRender::class)->handle($canvas);

    expect($renderJob->workspace_id)->toBe($workspace->id)
        ->and($renderJob->canvas_id)->toBe($canvas->id)
        ->and($renderJob->type)->toBe(RenderJob::TYPE_THUMBNAIL)
        ->and($renderJob->status)->toBe(RenderJob::STATUS_QUEUED)
        ->and($renderJob->target_url)->toBe('https://example.com/review')
        ->and($renderJob->payload['workspace_id'])->toBe($workspace->public_id)
        ->and($renderJob->payload['canvas_id'])->toBe($canvas->public_id)
        ->and($renderJob->payload['url'])->toBe('https://example.com/review')
        ->and($renderJob->payload['viewport']['width'])->toBe(1440);
});

test('safe canvas creation queues a thumbnail render job', function () {
    bindCanvasUrlSafety();
    [$workspace, $project, $owner] = createCanvasCreationProject();

    $this
        ->actingAs($owner)
        ->post(route('projects.canvases.store', $project->public_id), [
            'title' => 'Homepage Review',
            'source_url' => 'https://example.com',
        ])
        ->assertRedirect(route('projects.show', $project->public_id, false));

    $canvas = Canvas::query()
        ->where('project_id', $project->id)
        ->where('title', 'Homepage Review')
        ->firstOrFail();

    $this->assertDatabaseHas('render_jobs', [
        'workspace_id' => $workspace->id,
        'canvas_id' => $canvas->id,
        'type' => RenderJob::TYPE_THUMBNAIL,
        'status' => RenderJob::STATUS_QUEUED,
        'target_url' => 'https://example.com/',
    ]);
});
