<?php

use App\Models\Asset;
use App\Models\Canvas;
use App\Models\CanvasShareLink;
use App\Models\CommentThread;
use App\Models\RenderJob;
use Illuminate\Http\Testing\File;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config(['services.renderer.token' => 'renderer-test-token']);
    bindCanvasUrlSafety();
    Storage::fake('local');
    Storage::fake('public');
});

function screenshotAnchor(): array
{
    return [
        'normalized' => ['x' => 0.5, 'y' => 0.5],
        'viewport' => ['width' => 1280, 'height' => 800],
        'route' => ['path' => '/pricing'],
        'document' => ['x' => 640, 'y' => 2200],
        'selection' => ['selector' => 'main > h2', 'offset' => ['x' => 0.5, 'y' => 0.5], 'document' => ['x' => 640, 'y' => 2200]],
    ];
}

function commentWithScreenshotJob($test, $user, Canvas $canvas, string $visibility = 'public'): array
{
    $test->actingAs($user)->post(route('canvases.review.comment-threads.store', $canvas->public_id), [
        'body' => 'This heading is too small.',
        'visibility' => $visibility,
        'anchor' => screenshotAnchor(),
    ])->assertSessionHasNoErrors();

    $thread = CommentThread::query()->latest('id')->firstOrFail();
    // The review page opens the new comment from this.
    expect(session('created_thread_id'))->toBe($thread->public_id);

    return [$thread, RenderJob::query()->where('comment_thread_id', $thread->id)->sole()];
}

function uploadScreenshot($test, RenderJob $job)
{
    return $test->post("/api/internal/renderer/jobs/{$job->public_id}/upload-asset", [
        'file' => File::image('shot.jpg', 720, 480),
    ], ['X-Renderer-Token' => 'renderer-test-token', 'Accept' => 'application/json']);
}

test('a new comment queues a screenshot job for its page and point', function () {
    [, , $canvas, $member] = createCommentableCanvas();

    [, $job] = commentWithScreenshotJob($this, $member, $canvas);

    expect($job->type)->toBe(RenderJob::TYPE_COMMENT_SCREENSHOT)
        ->and($job->status)->toBe(RenderJob::STATUS_QUEUED)
        ->and($job->target_url)->toBe('https://example.com/pricing')
        ->and($job->payload['point'])->toEqual(['x' => 640, 'y' => 2200])
        ->and($job->payload['width'])->toBe(1280)
        // The website-check status only ever looks at thumbnail jobs.
        ->and($canvas->renderJobs()->count())->toBe(0);
});

test('unsafe destinations are never queued', function () {
    [, , $canvas, $member] = createCommentableCanvas();
    $canvas->forceFill(['normalized_url' => 'http://127.0.0.1/'])->save();

    $this->actingAs($member)->post(route('canvases.review.comment-threads.store', $canvas->public_id), [
        'body' => 'Local target.',
        'anchor' => screenshotAnchor(),
    ])->assertSessionHasNoErrors();

    expect(CommentThread::query()->count())->toBe(1)
        ->and(RenderJob::query()->count())->toBe(0);
});

test('the server stores the upload privately and links it to the thread', function () {
    [, , $canvas, $member] = createCommentableCanvas();
    [$thread, $job] = commentWithScreenshotJob($this, $member, $canvas);
    $job->forceFill(['status' => RenderJob::STATUS_RUNNING])->save();

    uploadScreenshot($this, $job)->assertOk()->assertJsonPath('asset.linked', true);

    $asset = $thread->fresh()->screenshotAsset;
    expect($asset)->not->toBeNull()
        ->and($asset->disk)->toBe('local')
        ->and($asset->path)->toStartWith("workspaces/{$canvas->workspace_id}/comment-screenshots/");
    Storage::disk('local')->assertExists($asset->path);

    // Success must not touch the canvas thumbnail or title, even if the renderer sends an asset.
    $this->postJson("/api/internal/renderer/jobs/{$job->public_id}/success", [
        'final_url' => 'https://example.com/pricing',
        'title' => 'Hijacked title',
        'asset' => ['disk' => 'public', 'path' => '../../.env'],
    ], ['X-Renderer-Token' => 'renderer-test-token'])->assertOk();

    expect($canvas->fresh()->thumbnail_asset_id)->toBeNull()
        ->and($canvas->fresh()->title)->not->toBe('Hijacked title')
        ->and(Asset::query()->count())->toBe(1);

    $this->actingAs($member)
        ->get(route('canvases.review', $canvas->public_id))
        ->assertInertia(fn (Assert $page) => $page->where('canvas.review.threads.0.hasScreenshot', true));
});

test('a new capture replaces the old screenshot', function () {
    [, , $canvas, $member] = createCommentableCanvas();
    [$thread, $job] = commentWithScreenshotJob($this, $member, $canvas);
    $job->forceFill(['status' => RenderJob::STATUS_RUNNING])->save();
    uploadScreenshot($this, $job)->assertOk();
    $first = $thread->fresh()->screenshotAsset;

    uploadScreenshot($this, $job)->assertOk();

    Storage::disk('local')->assertMissing($first->path);
    expect(Asset::withTrashed()->count())->toBe(1);
});

test('uploads are refused unless the job is running', function () {
    [, , $canvas, $member] = createCommentableCanvas();
    [$thread, $job] = commentWithScreenshotJob($this, $member, $canvas);

    uploadScreenshot($this, $job)->assertStatus(409);
    expect($thread->fresh()->screenshot_asset_id)->toBeNull();
});

test('members of the workspace can view it; other workspaces cannot', function () {
    [, , $canvas, $member] = createCommentableCanvas();
    [$thread, $job] = commentWithScreenshotJob($this, $member, $canvas);
    $job->forceFill(['status' => RenderJob::STATUS_RUNNING])->save();
    uploadScreenshot($this, $job);

    $response = $this->actingAs($member)->get(route('review.comment-threads.screenshot', $thread->public_id));
    $response->assertOk()
        ->assertHeader('Content-Type', 'image/jpeg')
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    $this->actingAs(createOutsider())->get(route('review.comment-threads.screenshot', $thread->public_id))->assertForbidden();
});

test('threads without a screenshot return not found', function () {
    [, , $canvas, $member] = createCommentableCanvas();
    [$thread] = commentWithScreenshotJob($this, $member, $canvas);

    $this->actingAs($member)->get(route('review.comment-threads.screenshot', $thread->public_id))->assertNotFound();
});

test('guests see screenshots of public threads on their canvas only', function () {
    [, , $canvas, $member, $owner] = createCommentableCanvas();
    $canvas->forceFill(['guest_access_mode' => Canvas::GUEST_ACCESS_LINK])->save();
    CanvasShareLink::query()->create(['canvas_id' => $canvas->id, 'token_hash' => hash('sha256', 'shot-guest'), 'created_by_user_id' => $owner->id]);

    [$public, $publicJob] = commentWithScreenshotJob($this, $member, $canvas);
    [$team, $teamJob] = commentWithScreenshotJob($this, $member, $canvas, 'team');
    foreach ([$publicJob, $teamJob] as $job) {
        $job->forceFill(['status' => RenderJob::STATUS_RUNNING])->save();
        uploadScreenshot($this, $job)->assertOk();
    }

    [, , $otherCanvas, , $otherOwner] = createCommentableCanvas();
    $otherCanvas->forceFill(['guest_access_mode' => Canvas::GUEST_ACCESS_LINK])->save();
    CanvasShareLink::query()->create(['canvas_id' => $otherCanvas->id, 'token_hash' => hash('sha256', 'other-shot'), 'created_by_user_id' => $otherOwner->id]);

    auth()->logout();
    $this->get("/guest/c/shot-guest/threads/{$public->public_id}/screenshot")->assertOk();
    $this->get("/guest/c/shot-guest/threads/{$team->public_id}/screenshot")->assertNotFound();
    $this->get("/guest/c/other-shot/threads/{$public->public_id}/screenshot")->assertNotFound();
});

test('recapturing queues one new screenshot per captured comment and replaces the old one', function () {
    [, , $canvas, $member] = createCommentableCanvas();
    [$thread, $job] = commentWithScreenshotJob($this, $member, $canvas);
    $job->forceFill(['status' => RenderJob::STATUS_RUNNING])->save();
    uploadScreenshot($this, $job)->assertOk();
    $job->forceFill(['status' => RenderJob::STATUS_SUCCEEDED])->save();
    $oldPath = $thread->fresh()->screenshotAsset->path;

    $this->artisan('canvascue:recapture-comment-screenshots', ['canvas' => $canvas->public_id])->assertSuccessful();
    // Running it again while the job is still waiting does not queue a duplicate.
    $this->artisan('canvascue:recapture-comment-screenshots', ['canvas' => $canvas->public_id])->assertSuccessful();

    $retake = RenderJob::query()->where('comment_thread_id', $thread->id)->where('status', RenderJob::STATUS_QUEUED)->sole();
    $retake->forceFill(['status' => RenderJob::STATUS_RUNNING])->save();
    uploadScreenshot($this, $retake)->assertOk();

    expect($thread->fresh()->screenshotAsset->path)->not->toBe($oldPath);
    Storage::disk('local')->assertMissing($oldPath);
});

test('recapturing needs a canvas or --all', function () {
    $this->artisan('canvascue:recapture-comment-screenshots')->assertExitCode(2);
    $this->artisan('canvascue:recapture-comment-screenshots', ['canvas' => '01NOTACANVAS'])->assertFailed();
});
