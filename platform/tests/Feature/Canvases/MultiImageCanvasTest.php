<?php

use App\Models\Canvas;
use App\Models\CanvasImage;
use App\Models\CanvasShareLink;
use App\Models\CommentThread;
use App\Models\WorkspaceMember;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/** ADR-009: several images per image canvas; replacing keeps comments; images follow versions. */
beforeEach(fn () => Storage::fake('local'));

function multiImageCanvas($test, int $count = 3): array
{
    [$workspace, , , , $owner] = createCommentableCanvas();
    $more = [];
    for ($i = 2; $i <= $count; $i++) {
        $more[] = UploadedFile::fake()->image("screen-{$i}.png", 100 * $i, 80);
    }
    $test->actingAs($owner)->post(route('workspaces.canvases.upload', $workspace->public_id), [
        'file' => UploadedFile::fake()->image('screen-1.png', 100, 80),
        'more_images' => $more,
    ])->assertSessionHasNoErrors();
    $canvas = Canvas::query()->where('type', Canvas::TYPE_IMAGE)->latest('id')->firstOrFail();

    return [$canvas, $owner, $workspace];
}

function imagesOf(Canvas $canvas)
{
    return $canvas->versions()->orderByDesc('version_number')->first()->images()->get();
}

function commentOnImage($test, $user, Canvas $canvas, string $path)
{
    return $test->actingAs($user)->post(route('canvases.review.comment-threads.store', $canvas->public_id), [
        'body' => 'Spacing is off here.',
        'anchor' => ['normalized' => ['x' => 0.3, 'y' => 0.6], 'viewport' => ['width' => 100, 'height' => 80], 'route' => ['path' => $path, 'title' => 'screen']],
    ])->assertSessionHasNoErrors();
}

test('uploading several images creates one canvas with an ordered image list; the first keeps the "/" anchor', function () {
    [$canvas, $owner] = multiImageCanvas($this);
    $images = imagesOf($canvas);

    expect($images->pluck('name')->all())->toBe(['screen-1.png', 'screen-2.png', 'screen-3.png'])
        ->and($images->pluck('position')->all())->toBe([0, 1, 2])
        ->and($images[0]->anchor_path)->toBe('/')
        ->and($images[1]->anchor_path)->toBe('/image/'.$images[1]->public_id)
        ->and($canvas->source_asset_id)->toBe($images[0]->source_asset_id);

    $this->actingAs($owner)->get(route('canvases.review', $canvas->public_id))
        ->assertInertia(fn (Assert $page) => $page
            ->has('canvas.asset.images', 3)
            ->where('canvas.asset.images.1.id', $images[1]->public_id)
            ->where('canvas.asset.images.1.path', $images[1]->anchor_path)
            ->where('canvas.asset.images.1.width', 200)
            ->where('canvas.asset.images.1.url', fn (string $url) => str_contains($url, 'image='.$images[1]->public_id) && ! str_contains($url, '&v=')));

    // Each image is served on its own; an id from elsewhere is not found.
    $this->actingAs($owner)->get(route('canvases.asset', [$canvas->public_id, 'image' => $images[2]->public_id]))->assertOk()->assertHeader('Content-Type', 'image/png');
    [$other] = multiImageCanvas($this, 2);
    $this->actingAs($owner)->get(route('canvases.asset', [$canvas->public_id, 'image' => imagesOf($other)[1]->public_id]))->assertNotFound();
});

test('editors add, rename and reorder images; the canvas thumbnail follows the first image', function () {
    [$canvas, $owner] = multiImageCanvas($this, 2);

    $this->actingAs($owner)->post(route('canvases.images.store', $canvas->public_id), [
        'files' => [UploadedFile::fake()->image('extra.png', 50, 50)],
    ], ['Accept' => 'application/json'])->assertCreated();
    $images = imagesOf($canvas);
    expect($images)->toHaveCount(3)->and($images[2]->name)->toBe('extra.png');

    $this->actingAs($owner)->patchJson(route('canvases.images.update', [$canvas->public_id, $images[2]->public_id]), ['name' => 'Checkout'])->assertOk();
    expect($images[2]->fresh()->name)->toBe('Checkout');

    $order = [$images[2]->public_id, $images[0]->public_id, $images[1]->public_id];
    $this->actingAs($owner)->postJson(route('canvases.images.reorder', $canvas->public_id), ['order' => $order])->assertOk();
    expect(imagesOf($canvas)->pluck('public_id')->all())->toBe($order)
        ->and($canvas->fresh()->thumbnail_asset_id)->toBe($images[2]->source_asset_id)
        // Anchor paths never move with the order.
        ->and(imagesOf($canvas)->pluck('anchor_path', 'public_id')->all())->toEqual($images->pluck('anchor_path', 'public_id')->all());

    $this->actingAs($owner)->postJson(route('canvases.images.reorder', $canvas->public_id), ['order' => [$images[0]->public_id]])
        ->assertUnprocessable()->assertJsonValidationErrors('order');
    $this->actingAs($owner)->postJson(route('canvases.images.store', $canvas->public_id), [
        'files' => [UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')],
    ])->assertUnprocessable();
});

test('replacing an image keeps its comments on it', function () {
    [$canvas, $owner] = multiImageCanvas($this, 2);
    $second = imagesOf($canvas)[1];
    commentOnImage($this, $owner, $canvas, $second->anchor_path);
    $oldAsset = $second->source_asset_id;

    $this->actingAs($owner)->post(route('canvases.images.replace', [$canvas->public_id, $second->public_id]), [
        'file' => UploadedFile::fake()->image('screen-2-fixed.png', 300, 80),
    ], ['Accept' => 'application/json'])->assertOk();

    $second->refresh();
    $thread = CommentThread::query()->where('canvas_id', $canvas->id)->sole();
    expect($second->source_asset_id)->not->toBe($oldAsset)
        ->and($second->name)->toBe('screen-2-fixed.png')
        ->and(data_get($thread->anchor, 'route.path'))->toBe($second->anchor_path)
        ->and(data_get($thread->anchor, 'normalized'))->toEqual(['x' => 0.3, 'y' => 0.6]);
});

test('images with comments, and the last image, cannot be deleted', function () {
    [$canvas, $owner] = multiImageCanvas($this, 3);
    [$first, $second, $third] = imagesOf($canvas)->all();
    commentOnImage($this, $owner, $canvas, $second->anchor_path);

    $this->actingAs($owner)->deleteJson(route('canvases.images.destroy', [$canvas->public_id, $second->public_id]))
        ->assertUnprocessable()->assertJsonValidationErrors('image');

    $this->actingAs($owner)->deleteJson(route('canvases.images.destroy', [$canvas->public_id, $first->public_id]))->assertOk();
    expect(imagesOf($canvas)->pluck('public_id')->all())->toBe([$second->public_id, $third->public_id])
        ->and(imagesOf($canvas)->pluck('position')->all())->toBe([0, 1])
        ->and($canvas->fresh()->source_asset_id)->toBe($second->source_asset_id);

    $this->actingAs($owner)->deleteJson(route('canvases.images.destroy', [$canvas->public_id, $third->public_id]))->assertOk();
    $this->actingAs($owner)->deleteJson(route('canvases.images.destroy', [$canvas->public_id, $second->public_id]))
        ->assertUnprocessable();
});

test('a new version copies the image list; only the latest version can change', function () {
    [$canvas, $owner] = multiImageCanvas($this, 2);
    $v1Images = imagesOf($canvas);

    $this->actingAs($owner)->post(route('canvases.versions.store', $canvas->public_id), [
        'file' => UploadedFile::fake()->image('screen-1-v2.png', 120, 80),
    ])->assertSessionHasNoErrors();

    $v2Images = imagesOf($canvas);
    expect($v2Images)->toHaveCount(2)
        ->and($v2Images->pluck('anchor_path')->all())->toBe($v1Images->pluck('anchor_path')->all())
        ->and($v2Images[0]->name)->toBe('screen-1-v2.png')
        ->and($v2Images[0]->source_asset_id)->not->toBe($v1Images[0]->source_asset_id)
        ->and($v2Images[1]->source_asset_id)->toBe($v1Images[1]->source_asset_id)
        // The old version keeps what was reviewed.
        ->and($v1Images[0]->fresh()->name)->toBe('screen-1.png');

    $this->actingAs($owner)->patchJson(route('canvases.images.update', [$canvas->public_id, $v1Images[1]->public_id]), ['name' => 'Old'])
        ->assertUnprocessable();
});

test('only editors manage images, and never on another canvas', function () {
    [$canvas, $owner, $workspace] = multiImageCanvas($this, 2);
    $image = imagesOf($canvas)[1];

    $outsider = createOutsider();
    $this->actingAs($outsider)->postJson(route('canvases.images.store', $canvas->public_id), [
        'files' => [UploadedFile::fake()->image('x.png', 10, 10)],
    ])->assertForbidden();
    $this->actingAs($outsider)->deleteJson(route('canvases.images.destroy', [$canvas->public_id, $image->public_id]))->assertForbidden();

    [$other] = multiImageCanvas($this, 2);
    $this->actingAs($owner)->deleteJson(route('canvases.images.destroy', [$other->public_id, $image->public_id]))->assertNotFound();
    expect(CanvasImage::query()->whereKey($image->id)->exists())->toBeTrue();

    // Website canvases have no images to manage.
    [, , $website, , $websiteOwner] = createCommentableCanvas();
    $this->actingAs($websiteOwner)->postJson(route('canvases.images.store', $website->public_id), [
        'files' => [UploadedFile::fake()->image('x.png', 10, 10)],
    ])->assertNotFound();
});

test('guests see every image through their own link', function () {
    [$canvas, $owner] = multiImageCanvas($this, 2);
    $canvas->forceFill(['guest_access_mode' => Canvas::GUEST_ACCESS_LINK])->save();
    CanvasShareLink::query()->create(['canvas_id' => $canvas->id, 'token_hash' => hash('sha256', 'multi-guest'), 'created_by_user_id' => $owner->id]);
    $second = imagesOf($canvas)[1];

    auth()->logout();
    $this->get('/guest/c/multi-guest/asset?image='.$second->public_id)->assertOk()->assertHeader('Content-Type', 'image/png');
    $this->get('/guest/c/multi-guest')
        ->assertInertia(fn (Assert $page) => $page->has('canvas.asset.images', 2)
            ->where('canvas.asset.images.1.url', fn (string $url) => str_starts_with($url, '/guest/c/multi-guest/asset?image='.$second->public_id)));
    $this->postJson(route('canvases.images.store', $canvas->public_id), ['files' => [UploadedFile::fake()->image('x.png', 10, 10)]])->assertUnauthorized();
});

test('a member who cannot edit the canvas cannot change its images', function () {
    [$workspace, $project, , $member, $owner] = createCommentableCanvas(WorkspaceMember::ROLE_MEMBER);
    $this->actingAs($owner)->post(route('projects.canvases.upload', $project->public_id), [
        'file' => UploadedFile::fake()->image('a.png', 10, 10),
        'more_images' => [UploadedFile::fake()->image('b.png', 10, 10)],
    ])->assertSessionHasNoErrors();
    $canvas = Canvas::query()->where('type', Canvas::TYPE_IMAGE)->sole();

    $this->actingAs($member)->postJson(route('canvases.images.reorder', $canvas->public_id), ['order' => imagesOf($canvas)->pluck('public_id')->reverse()->values()->all()])
        ->assertForbidden();
});

test('the migration backfills one "/" image per version for existing image canvases', function () {
    [$canvas] = multiImageCanvas($this, 1);
    $this->actingAs($canvas->creator)->post(route('canvases.versions.store', $canvas->public_id), [])->assertSessionHasNoErrors();
    $migration = require database_path('migrations/2026_11_20_140000_create_canvas_images_table.php');

    // Simulate a database from before ADR-009, then run the migration.
    $migration->down();
    $migration->up();

    $rows = CanvasImage::query()->where('canvas_id', $canvas->id)->orderBy('canvas_version_id')->get();
    expect($rows)->toHaveCount(2)
        ->and($rows->pluck('anchor_path')->unique()->all())->toBe(['/'])
        ->and($rows->pluck('source_asset_id')->unique()->all())->toBe([$canvas->source_asset_id])
        ->and($rows[0]->name)->toBe('screen-1.png');
});
