<?php

use App\Models\Canvas;
use App\Models\RenderJob;
use Inertia\Testing\AssertableInertia as Assert;

test('refreshing a website canvas preview queues a new capture; outsiders cannot', function () {
    bindCanvasUrlSafety();
    [, , $canvas, , $owner] = createCommentableCanvas();

    $this->actingAs($owner)->postJson(route('canvases.thumbnail.refresh', $canvas->public_id))->assertOk()->assertJsonPath('status', 'queued');
    expect(RenderJob::query()->where('canvas_id', $canvas->id)->where('type', RenderJob::TYPE_THUMBNAIL)->count())->toBe(1);

    $this->actingAs(createOutsider())->postJson(route('canvases.thumbnail.refresh', $canvas->public_id))->assertForbidden();
});

test('extension-only canvases are never fetched for a preview', function () {
    [, , $canvas, , $owner] = createCommentableCanvas();
    $canvas->forceFill(['settings' => ['extension_only' => true]])->save();

    $this->actingAs($owner)->postJson(route('canvases.thumbnail.refresh', $canvas->public_id))->assertUnprocessable();
    expect(RenderJob::query()->count())->toBe(0);
});

test('a new version can be named, and the name shows in the versions list', function () {
    [, , $canvas, , $owner] = createCommentableCanvas();

    $this->actingAs($owner)->post(route('canvases.versions.store', $canvas->public_id), ['name' => 'Homepage redesign'])->assertSessionHasNoErrors();

    $version = $canvas->versions()->orderByDesc('version_number')->first();
    expect($version->version_number)->toBe(2)->and($version->name)->toBe('Homepage redesign');

    $this->actingAs($owner)->get(route('canvases.review', $canvas->public_id))
        ->assertInertia(fn (Assert $page) => $page->where('canvas.versions.0.name', 'Homepage redesign'));

    $this->actingAs($owner)->post(route('canvases.versions.store', $canvas->public_id), ['name' => str_repeat('x', 121)])->assertSessionHasErrors('name');
});
