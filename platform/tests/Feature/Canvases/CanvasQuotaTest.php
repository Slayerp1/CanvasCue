<?php

use App\Models\UsageCounter;

test('canvas creation is blocked when the workspace quota is exhausted', function () {
    bindCanvasUrlSafety();
    [$workspace, $project, $owner] = createCanvasCreationProject();
    config(['canvascue.quotas.canvas_limit' => 1]);

    UsageCounter::create(['workspace_id' => $workspace->id, 'canvas_count' => 1, 'canvas_limit' => 1]);

    $this->actingAs($owner)
        ->from(route('dashboard'))
        ->post(route('projects.canvases.store', $project->public_id), ['source_url' => 'https://example.com'])
        ->assertRedirect(route('dashboard'))
        ->assertSessionHasErrors('source_url');

    expect($workspace->fresh()->canvases()->count())->toBe(0);
});

test('canvas quota is reserved only inside the successful creation transaction', function () {
    bindCanvasUrlSafety();
    [$workspace, $project, $owner] = createCanvasCreationProject();

    $this->actingAs($owner)
        ->post(route('projects.canvases.store', $project->public_id), ['source_url' => 'https://example.com'])
        ->assertRedirect(route('projects.show', $project->public_id, false));

    expect(UsageCounter::where('workspace_id', $workspace->id)->value('canvas_count'))->toBe(1);
});
