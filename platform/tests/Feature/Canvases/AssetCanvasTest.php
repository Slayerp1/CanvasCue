<?php

use App\Models\Asset;
use App\Models\Canvas;
use App\Models\CanvasShareLink;
use App\Models\CommentThread;
use App\Models\RenderJob;
use App\Models\WorkspaceMember;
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
            ->where('canvas.asset.url', "/canvases/{$canvas->public_id}/asset?version=1")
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
        ->assertInertia(fn (Assert $page) => $page->where('canvas.asset.url', '/guest/c/img-guest/asset?version=1'));
});

test('image canvases show on the dashboard and can be renamed without a website URL', function () {
    [$workspace, , , , $owner] = createCommentableCanvas();
    uploadCanvas($this, $owner, $workspace, UploadedFile::fake()->image('a.png', 10, 10));
    $canvas = Canvas::query()->where('type', Canvas::TYPE_IMAGE)->sole();

    $this->actingAs($owner)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('unassignedCanvases.0.canvasType', 'image')
        ->where('unassignedCanvases.0.thumbnailUrl', fn (string $url) => str_starts_with($url, "/canvases/{$canvas->public_id}/thumbnail?v=")));

    $this->actingAs($owner)->postJson(route('canvases.settings-details.update', $canvas->public_id), [
        'title' => 'Renamed board',
        'owner_id' => $owner->public_id,
        'notification_preference' => 'all',
    ])->assertOk();

    expect($canvas->fresh()->title)->toBe('Renamed board')
        ->and($canvas->fresh()->normalized_url)->toBe('');
});

test('a PDF uploaded with a page-1 preview gets it as a private dashboard thumbnail', function () {
    [$workspace, , , , $owner] = createCommentableCanvas();

    $this->actingAs($owner)->post(route('workspaces.canvases.upload', $workspace->public_id), [
        'file' => pdfUpload(),
        'thumbnail' => UploadedFile::fake()->image('thumbnail.jpg', 400, 520),
    ])->assertSessionHasNoErrors();

    $canvas = Canvas::query()->where('type', Canvas::TYPE_PDF)->sole();
    $thumbnail = $canvas->thumbnailAsset;
    expect($thumbnail)->not->toBeNull()
        ->and($thumbnail->disk)->toBe('local')
        ->and($thumbnail->mime_type)->toBe('image/jpeg')
        ->and($canvas->thumbnailUrl())->toStartWith("/canvases/{$canvas->public_id}/thumbnail?v=");

    $this->actingAs($owner)->get(route('canvases.thumbnail', $canvas->public_id))
        ->assertOk()->assertHeader('Content-Type', 'image/jpeg')->assertHeader('X-Content-Type-Options', 'nosniff');
    $this->actingAs(createOutsider())->get(route('canvases.thumbnail', $canvas->public_id))->assertForbidden();
});

test('editors can add a PDF thumbnail later; others and disguised files cannot', function () {
    [$workspace, , , , $owner] = createCommentableCanvas();
    uploadCanvas($this, $owner, $workspace, pdfUpload());
    $canvas = Canvas::query()->where('type', Canvas::TYPE_PDF)->sole();
    expect($canvas->thumbnail_asset_id)->toBeNull();

    $this->actingAs(createOutsider())
        ->post(route('canvases.thumbnail.store', $canvas->public_id), ['thumbnail' => UploadedFile::fake()->image('t.jpg', 10, 10)])
        ->assertForbidden();
    $this->actingAs($owner)
        ->postJson(route('canvases.thumbnail.store', $canvas->public_id), ['thumbnail' => realUpload('t.jpg', '<html><script>alert(1)</script>')])
        ->assertUnprocessable();

    $this->actingAs($owner)
        ->postJson(route('canvases.thumbnail.store', $canvas->public_id), ['thumbnail' => UploadedFile::fake()->image('t.png', 300, 400)])
        ->assertCreated();
    $first = $canvas->fresh()->thumbnailAsset;

    // Replacing removes the previous file.
    $this->actingAs($owner)
        ->postJson(route('canvases.thumbnail.store', $canvas->public_id), ['thumbnail' => UploadedFile::fake()->image('t2.jpg', 300, 400)])
        ->assertCreated();
    Storage::disk('local')->assertMissing($first->path);
    expect($canvas->fresh()->thumbnailAsset->mime_type)->toBe('image/jpeg');
});

test('thumbnails can only be posted for PDF canvases', function () {
    [, , $website, , $owner] = createCommentableCanvas();

    $this->actingAs($owner)
        ->postJson(route('canvases.thumbnail.store', $website->public_id), ['thumbnail' => UploadedFile::fake()->image('t.jpg', 10, 10)])
        ->assertNotFound();
});

test('a new version of an image canvas reviews a replacement image; old versions keep theirs', function () {
    [$workspace, , , , $owner] = createCommentableCanvas();
    uploadCanvas($this, $owner, $workspace, UploadedFile::fake()->image('v1.png', 100, 100));
    $canvas = Canvas::query()->where('type', Canvas::TYPE_IMAGE)->sole();
    $first = $canvas->source_asset_id;

    $this->actingAs($owner)
        ->post(route('canvases.versions.store', $canvas->public_id), ['file' => UploadedFile::fake()->image('v2.jpg', 200, 150)])
        ->assertSessionHasNoErrors();

    $canvas->refresh();
    $v1 = $canvas->versions()->where('version_number', 1)->sole();
    $v2 = $canvas->versions()->where('version_number', 2)->sole();
    expect($v1->source_asset_id)->toBe($first)
        ->and($v2->source_asset_id)->toBe($canvas->source_asset_id)
        ->and($canvas->source_asset_id)->not->toBe($first)
        ->and($canvas->thumbnail_asset_id)->toBe($canvas->source_asset_id);

    $this->actingAs($owner)->get(route('canvases.asset', [$canvas->public_id, 'version' => 1]))->assertHeader('Content-Type', 'image/png');
    $this->actingAs($owner)->get(route('canvases.asset', [$canvas->public_id, 'version' => 2]))->assertHeader('Content-Type', 'image/jpeg');
    $this->actingAs($owner)->get(route('canvases.asset', [$canvas->public_id, 'version' => 9]))->assertNotFound();

    $this->actingAs($owner)->get(route('canvases.review', [$canvas->public_id, 'version' => 1]))
        ->assertInertia(fn (Assert $page) => $page->where('canvas.asset.url', "/canvases/{$canvas->public_id}/asset?version=1")->where('canvas.asset.width', 100));
});

test('replacement files must match the canvas kind, and only editors can add versions', function () {
    [$workspace, , , , $owner] = createCommentableCanvas();
    uploadCanvas($this, $owner, $workspace, pdfUpload());
    $canvas = Canvas::query()->where('type', Canvas::TYPE_PDF)->sole();

    $this->actingAs($owner)
        ->post(route('canvases.versions.store', $canvas->public_id), ['file' => UploadedFile::fake()->image('not-a-pdf.png', 10, 10)])
        ->assertSessionHasErrors('file');
    $this->actingAs(createOutsider())
        ->post(route('canvases.versions.store', $canvas->public_id), ['file' => pdfUpload('v2.pdf')])
        ->assertForbidden();

    expect($canvas->versions()->count())->toBe(1)
        ->and(Asset::query()->count())->toBe(1);

    // A valid replacement PDF clears the old page-1 thumbnail so it is regenerated.
    $this->actingAs($owner)->postJson(route('canvases.thumbnail.store', $canvas->public_id), ['thumbnail' => UploadedFile::fake()->image('t.jpg', 10, 10)]);
    $this->actingAs($owner)->post(route('canvases.versions.store', $canvas->public_id), ['file' => pdfUpload('v2.pdf')])->assertSessionHasNoErrors();
    expect($canvas->fresh()->thumbnail_asset_id)->toBeNull()
        ->and($canvas->versions()->count())->toBe(2);
});

test('guests may download the original only when the workspace allows it; viewing always works', function () {
    [$workspace, , , , $owner] = createCommentableCanvas();
    uploadCanvas($this, $owner, $workspace, UploadedFile::fake()->image('a.png', 10, 10));
    $canvas = Canvas::query()->where('type', Canvas::TYPE_IMAGE)->sole();
    $canvas->forceFill(['guest_access_mode' => Canvas::GUEST_ACCESS_LINK])->save();
    CanvasShareLink::query()->create(['canvas_id' => $canvas->id, 'token_hash' => hash('sha256', 'dl-guest'), 'created_by_user_id' => $owner->id]);
    auth()->logout();

    $this->get('/guest/c/dl-guest/asset?download=1')->assertOk()->assertHeader('Content-Disposition', 'attachment; filename=a.png');
    $this->get('/guest/c/dl-guest')->assertInertia(fn (Assert $page) => $page->where('canvas.asset.downloadUrl', '/guest/c/dl-guest/asset?version=1&download=1'));

    $workspace->forceFill(['settings' => ['asset_downloads_enabled' => false]])->save();

    $this->get('/guest/c/dl-guest/asset?download=1')->assertForbidden();
    $this->get('/guest/c/dl-guest/asset')->assertOk();
    $this->get('/guest/c/dl-guest')->assertInertia(fn (Assert $page) => $page->where('canvas.asset.downloadUrl', null));

    // Members can always download.
    $this->actingAs($owner)->get(route('canvases.asset', [$canvas->public_id, 'download' => 1]))->assertOk();
});

test('only workspace owners and admins can change the download setting', function () {
    [$workspace, , , $member] = createCommentableCanvas(WorkspaceMember::ROLE_MEMBER);

    $this->actingAs($member)->withSession(['active_workspace_id' => $workspace->id])
        ->post(route('account.settings.update'), ['asset_downloads_enabled' => false])
        ->assertForbidden();
    expect($workspace->fresh()->guestAssetDownloadsEnabled())->toBeTrue();
});

test('file canvases created from a project page land in that project and return to it', function () {
    [$workspace, $project, , , $owner] = createCommentableCanvas();
    [, $foreignProject] = createCommentableCanvas();

    $this->actingAs($owner)
        ->post(route('projects.canvases.upload', $project->public_id), ['file' => UploadedFile::fake()->image('hero.png', 20, 20)])
        ->assertRedirect(route('projects.show', $project->public_id, false));
    expect(Canvas::query()->where('title', 'hero')->sole()->project_id)->toBe($project->id);

    // Another workspace's project is refused.
    $this->actingAs($owner)
        ->post(route('projects.canvases.upload', $foreignProject->public_id), ['file' => UploadedFile::fake()->image('x.png', 20, 20)])
        ->assertForbidden();
});
