<?php

use App\Models\Asset;
use App\Models\Canvas;
use App\Models\CanvasShareLink;
use App\Models\CommentThread;
use App\Models\RenderJob;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => Storage::fake('local'));

function realUpload(string $name, string $contents): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'canvas');
    file_put_contents($path, $contents);

    return new UploadedFile($path, $name, null, null, true);
}

function pdfUpload(string $name = 'brochure.pdf'): UploadedFile
{
    return realUpload($name, "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n");
}

function uploadCanvas($test, $user, $workspace, UploadedFile $file, ?string $title = null)
{
    return $test->actingAs($user)->post(route('workspaces.canvases.upload', $workspace->public_id), array_filter([
        'file' => $file,
        'title' => $title,
    ]));
}

test('uploading an image creates an image canvas stored privately, with the image as thumbnail', function () {
    [$workspace, , , , $owner] = createCommentableCanvas();

    uploadCanvas($this, $owner, $workspace, UploadedFile::fake()->image('Homepage mockup.png', 800, 600))
        ->assertRedirect(route('dashboard'))
        ->assertSessionHasNoErrors();

    $canvas = Canvas::query()->where('type', Canvas::TYPE_IMAGE)->sole();
    $asset = $canvas->sourceAsset;

    expect($canvas->title)->toBe('Homepage mockup')
        ->and($canvas->normalized_url)->toBe('')
        ->and($canvas->thumbnail_asset_id)->toBe($asset->id)
        ->and($canvas->versions()->count())->toBe(1)
        ->and($asset->disk)->toBe('local')
        ->and($asset->mime_type)->toBe('image/png')
        ->and($asset->metadata)->toEqual(['width' => 800, 'height' => 600])
        ->and($asset->path)->toStartWith("workspaces/{$workspace->id}/canvas-assets/")
        // Image canvases never queue website renders.
        ->and(RenderJob::query()->where('canvas_id', $canvas->id)->count())->toBe(0);
    Storage::disk('local')->assertExists($asset->path);
});

test('uploading a PDF creates a PDF canvas with a custom title', function () {
    [$workspace, , , , $owner] = createCommentableCanvas();

    uploadCanvas($this, $owner, $workspace, pdfUpload(), 'Spring brochure')->assertSessionHasNoErrors();

    $canvas = Canvas::query()->where('type', Canvas::TYPE_PDF)->sole();
    expect($canvas->title)->toBe('Spring brochure')
        ->and($canvas->thumbnail_asset_id)->toBeNull()
        ->and($canvas->sourceAsset->mime_type)->toBe('application/pdf');
});

test('the type comes from the file contents; unsupported or disguised files are rejected', function (UploadedFile $file) {
    [$workspace, , , , $owner] = createCommentableCanvas();
    $before = Canvas::query()->count();

    uploadCanvas($this, $owner, $workspace, $file)->assertSessionHasErrors('file');

    expect(Canvas::query()->count())->toBe($before)
        ->and(Asset::query()->count())->toBe(0);
})->with([
    'html renamed to png' => fn () => realUpload('mockup.png', '<!doctype html><script>alert(1)</script>'),
    'svg' => fn () => realUpload('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
    'text renamed to pdf' => fn () => realUpload('doc.pdf', 'just text'),
    'oversized' => fn () => UploadedFile::fake()->create('huge.pdf', Canvas::ASSET_MAX_KILOBYTES + 1, 'application/pdf'),
]);

test('people outside the workspace cannot upload canvases into it', function () {
    [$workspace] = createCommentableCanvas();

    uploadCanvas($this, createOutsider(), $workspace, UploadedFile::fake()->image('x.png'))->assertForbidden();
    expect(Canvas::query()->where('type', Canvas::TYPE_IMAGE)->count())->toBe(0);
});

test('project uploads land in the project', function () {
    [, $project, , , $owner] = createCommentableCanvas();

    $this->actingAs($owner)
        ->post(route('projects.canvases.upload', $project->public_id), ['file' => UploadedFile::fake()->image('a.jpg', 20, 20)])
        ->assertSessionHasNoErrors();

    expect(Canvas::query()->where('type', Canvas::TYPE_IMAGE)->sole()->project_id)->toBe($project->id);
});

test('the file is served to members with defensive headers, never to other workspaces', function () {
    [$workspace, , , $member, $owner] = createCommentableCanvas();
    uploadCanvas($this, $owner, $workspace, UploadedFile::fake()->image('a.png', 10, 10));
    $canvas = Canvas::query()->where('type', Canvas::TYPE_IMAGE)->sole();

    $this->actingAs($member)->get(route('canvases.asset', $canvas->public_id))
        ->assertOk()
        ->assertHeader('Content-Type', 'image/png')
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    $this->actingAs(createOutsider())->get(route('canvases.asset', $canvas->public_id))->assertForbidden();
});

test('website canvases have no asset to serve', function () {
    [, , $canvas, $member] = createCommentableCanvas();

    $this->actingAs($member)->get(route('canvases.asset', $canvas->public_id))->assertNotFound();
});

test('the review page describes the asset, and comments on it never queue website screenshots', function () {
    config(['services.renderer.token' => 'renderer-test-token']);
    [$workspace, , , , $owner] = createCommentableCanvas();
    uploadCanvas($this, $owner, $workspace, UploadedFile::fake()->image('board.png', 1200, 900));
    $canvas = Canvas::query()->where('type', Canvas::TYPE_IMAGE)->sole();

    $this->actingAs($owner)->get(route('canvases.review', $canvas->public_id))
        ->assertInertia(fn (Assert $page) => $page
            ->where('canvas.type', 'image')
            ->where('canvas.asset.kind', 'image')
            ->where('canvas.asset.url', "/canvases/{$canvas->public_id}/asset")
            ->where('canvas.asset.width', 1200));

    $this->actingAs($owner)->post(route('canvases.review.comment-threads.store', $canvas->public_id), [
        'body' => 'Logo needs more room.',
        'anchor' => [
            'normalized' => ['x' => 0.25, 'y' => 0.4],
            'viewport' => ['width' => 1200, 'height' => 900],
            'route' => ['path' => '/', 'title' => 'board.png'],
        ],
    ])->assertSessionHasNoErrors();

    $thread = CommentThread::query()->where('canvas_id', $canvas->id)->sole();
    expect(data_get($thread->anchor, 'normalized'))->toEqual(['x' => 0.25, 'y' => 0.4])
        ->and(RenderJob::query()->count())->toBe(0);
});

test('guests reach the asset only through their own canvas link', function () {
    [$workspace, , , , $owner] = createCommentableCanvas();
    uploadCanvas($this, $owner, $workspace, UploadedFile::fake()->image('a.png', 10, 10));
    $canvas = Canvas::query()->where('type', Canvas::TYPE_IMAGE)->sole();
    $canvas->forceFill(['guest_access_mode' => Canvas::GUEST_ACCESS_LINK])->save();
    CanvasShareLink::query()->create(['canvas_id' => $canvas->id, 'token_hash' => hash('sha256', 'img-guest'), 'created_by_user_id' => $owner->id]);

    [, , $website, , $websiteOwner] = createCommentableCanvas();
    $website->forceFill(['guest_access_mode' => Canvas::GUEST_ACCESS_LINK])->save();
    CanvasShareLink::query()->create(['canvas_id' => $website->id, 'token_hash' => hash('sha256', 'web-guest'), 'created_by_user_id' => $websiteOwner->id]);

    auth()->logout();
    $this->get('/guest/c/img-guest/asset')->assertOk()->assertHeader('Content-Type', 'image/png');
    $this->get('/guest/c/web-guest/asset')->assertNotFound();
    $this->get('/guest/c/not-a-token/asset')->assertNotFound();
    $this->get('/guest/c/img-guest')
        ->assertInertia(fn (Assert $page) => $page->where('canvas.asset.url', '/guest/c/img-guest/asset'));
});

test('image canvases show on the dashboard and can be renamed without a website URL', function () {
    [$workspace, , , , $owner] = createCommentableCanvas();
    uploadCanvas($this, $owner, $workspace, UploadedFile::fake()->image('a.png', 10, 10));
    $canvas = Canvas::query()->where('type', Canvas::TYPE_IMAGE)->sole();

    $this->actingAs($owner)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('unassignedCanvases.0.canvasType', 'image')
        ->where('unassignedCanvases.0.thumbnailUrl', fn (string $url) => str_starts_with($url, "/canvases/{$canvas->public_id}/asset?v=")));

    $this->actingAs($owner)->postJson(route('canvases.settings-details.update', $canvas->public_id), [
        'title' => 'Renamed board',
        'owner_id' => $owner->public_id,
        'notification_preference' => 'all',
    ])->assertOk();

    expect($canvas->fresh()->title)->toBe('Renamed board')
        ->and($canvas->fresh()->normalized_url)->toBe('');
});
