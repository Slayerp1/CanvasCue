<?php

use App\Domain\Storage\PruneOrphanedStorage;
use App\Models\Asset;
use App\Models\Canvas;
use App\Models\CanvasImage;
use App\Models\Comment;
use App\Models\CommentAttachment;
use App\Models\CommentThread;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/** The storage clean-up removes only files nothing uses, and never anything recent. */
beforeEach(function () {
    Storage::fake('local');
    Storage::fake('public');
});

function storedAsset(int $workspaceId, string $folder = 'canvas-assets', array $attributes = [], string $disk = 'local'): Asset
{
    $path = $attributes['path'] ?? "workspaces/{$workspaceId}/{$folder}/".strtolower((string) Str::ulid()).'.png';
    if (! Storage::disk($disk)->exists($path)) {
        Storage::disk($disk)->put($path, 'bytes');
    }

    return Asset::query()->create([
        'workspace_id' => $workspaceId,
        'disk' => $disk,
        'path' => $path,
        'original_name' => 'file.png',
        'mime_type' => 'image/png',
        'size_bytes' => 5,
        ...$attributes,
    ]);
}

function pruneLater(int $hours = 48, bool $dryRun = false): array
{
    // Rows look old after travelling; files on disk keep their real time, which is also older than the cutoff.
    test()->travel($hours)->hours();

    return app(PruneOrphanedStorage::class)->handle(24, $dryRun);
}

function stillThere(Asset $asset): bool
{
    return Asset::withTrashed()->whereKey($asset->id)->exists() && Storage::disk($asset->disk)->exists($asset->path);
}

test('files in use are never removed, including those of deleted canvases', function () {
    [$workspace, $project, $canvas, , $owner] = createCommentableCanvas();
    $ws = $workspace->id;

    $source = storedAsset($ws);
    $thumbnail = storedAsset($ws, 'canvas-thumbnails');
    $canvas->forceFill(['source_asset_id' => $source->id, 'thumbnail_asset_id' => $thumbnail->id])->save();

    $versionFile = storedAsset($ws);
    $canvas->versions()->firstOrFail()->forceFill(['source_asset_id' => $versionFile->id])->save();

    $imageFile = storedAsset($ws);
    CanvasImage::query()->create(['workspace_id' => $ws, 'canvas_id' => $canvas->id, 'canvas_version_id' => $canvas->versions()->firstOrFail()->id, 'position' => 0, 'source_asset_id' => $imageFile->id, 'anchor_path' => '/']);

    $screenshot = storedAsset($ws, 'comment-screenshots');
    $thread = CommentThread::factory()->create(['workspace_id' => $ws, 'project_id' => $project->id, 'canvas_id' => $canvas->id, 'created_by_user_id' => $owner->id, 'screenshot_asset_id' => $screenshot->id]);
    $attachment = storedAsset($ws, 'comment-attachments');
    $comment = Comment::factory()->create(['comment_thread_id' => $thread->id, 'workspace_id' => $ws, 'author_user_id' => $owner->id]);
    CommentAttachment::query()->create(['workspace_id' => $ws, 'comment_id' => $comment->id, 'asset_id' => $attachment->id]);

    // A deleted canvas keeps its files: removing those is a retention decision, not clean-up.
    [$otherWorkspace, , $deletedCanvas] = createCommentableCanvas();
    $deletedFile = storedAsset($otherWorkspace->id);
    $deletedCanvas->forceFill(['source_asset_id' => $deletedFile->id])->save();
    $deletedCanvas->delete();

    $report = pruneLater();

    foreach ([$source, $thumbnail, $versionFile, $imageFile, $screenshot, $attachment, $deletedFile] as $asset) {
        expect(stillThere($asset))->toBeTrue();
    }
    expect($report['orphanAssets'])->toBe(0)->and($report['strayFiles'])->toBe(0);
});

test('unused files older than the grace period are removed; recent ones stay', function () {
    [$workspace] = createCommentableCanvas();
    $old = storedAsset($workspace->id);
    $this->travel(30)->hours();
    $recent = storedAsset($workspace->id);

    $report = app(PruneOrphanedStorage::class)->handle(24);

    expect(stillThere($old))->toBeFalse()
        ->and(Asset::withTrashed()->whereKey($old->id)->exists())->toBeFalse()
        ->and(stillThere($recent))->toBeTrue()
        ->and($report['orphanAssets'])->toBe(1)
        ->and($report['bytes'])->toBe(5);
});

test('a deleted version and a replaced image free their files, unless an older version still uses them', function () {
    [$workspace, , , , $owner] = createCommentableCanvas();
    $this->actingAs($owner)->post(route('workspaces.canvases.upload', $workspace->public_id), [
        'file' => UploadedFile::fake()->image('one.png', 10, 10),
        'more_images' => [UploadedFile::fake()->image('two.png', 10, 10)],
    ])->assertSessionHasNoErrors();
    $canvas = Canvas::query()->where('type', Canvas::TYPE_IMAGE)->sole();
    $v1Second = $canvas->versions()->where('version_number', 1)->sole()->images()->get()[1];

    // Version 2 copies the list; replacing image two there keeps v1's file (v1 still shows it).
    $this->actingAs($owner)->post(route('canvases.versions.store', $canvas->public_id))->assertSessionHasNoErrors();
    $v2Second = $canvas->versions()->where('version_number', 2)->sole()->images()->get()[1];
    $this->actingAs($owner)->post(route('canvases.images.replace', [$canvas->public_id, $v2Second->public_id]), [
        'file' => UploadedFile::fake()->image('two-fixed.png', 10, 10),
    ], ['Accept' => 'application/json'])->assertOk();
    $replacedOriginal = Asset::query()->findOrFail($v1Second->source_asset_id);

    pruneLater();
    expect(stillThere($replacedOriginal))->toBeTrue();

    // Replacing again in v2: the intermediate file is used by nothing and goes.
    $intermediate = Asset::query()->findOrFail($v2Second->fresh()->source_asset_id);
    $this->actingAs($owner)->post(rtrim(config('app.url'), '/').route('canvases.images.replace', [$canvas->public_id, $v2Second->public_id], false), [
        'file' => UploadedFile::fake()->image('two-final.png', 10, 10),
    ], ['Accept' => 'application/json'])->assertOk();

    // Deleting version 1 frees the original image two (no other version uses it).
    $this->actingAs($owner)->delete(route('canvases.versions.destroy', [$canvas->public_id, $canvas->versions()->where('version_number', 1)->sole()->public_id], false));

    pruneLater();
    expect(stillThere($intermediate))->toBeFalse()
        ->and(stillThere($replacedOriginal))->toBeFalse()
        ->and(stillThere(Asset::query()->findOrFail($v2Second->fresh()->source_asset_id)))->toBeTrue();
});

test('old thumbnail records sharing the live thumbnail path are cleared without deleting the file', function () {
    [$workspace, , $canvas] = createCommentableCanvas();
    $path = "thumbnails/ws/{$canvas->public_id}.jpg";
    $first = storedAsset($workspace->id, attributes: ['path' => $path], disk: 'public');
    $second = storedAsset($workspace->id, attributes: ['path' => $path], disk: 'public');
    $current = storedAsset($workspace->id, attributes: ['path' => $path], disk: 'public');
    $canvas->forceFill(['thumbnail_asset_id' => $current->id])->save();

    $report = pruneLater();

    expect(Asset::withTrashed()->whereKey([$first->id, $second->id])->count())->toBe(0)
        ->and(Storage::disk('public')->exists($path))->toBeTrue()
        ->and(stillThere($current))->toBeTrue()
        ->and($report['rowsOnly'])->toBe(2)
        ->and($report['orphanAssets'])->toBe(0);
});

test('stray files in CanvasCue folders are removed; recent files and other folders are left alone', function () {
    [$workspace] = createCommentableCanvas();
    $disk = Storage::disk('local');
    $ws = $workspace->id;
    $disk->put("workspaces/{$ws}/canvas-assets/stray.png", 'x');
    $disk->put("workspaces/{$ws}/comment-attachments/fresh.png", 'x');
    touch($disk->path("workspaces/{$ws}/comment-attachments/fresh.png"), time() + 3 * 86400);
    $disk->put("workspaces/{$ws}/exports/report.csv", 'keep');
    $disk->put('unrelated/notes.txt', 'keep');
    Storage::disk('public')->put('thumbnails/ws/old.jpg', 'x');
    Storage::disk('public')->put('avatars/me.jpg', 'keep');

    $report = pruneLater();

    expect($disk->exists("workspaces/{$ws}/canvas-assets/stray.png"))->toBeFalse()
        ->and(Storage::disk('public')->exists('thumbnails/ws/old.jpg'))->toBeFalse()
        ->and($disk->exists("workspaces/{$ws}/comment-attachments/fresh.png"))->toBeTrue()
        ->and($disk->exists("workspaces/{$ws}/exports/report.csv"))->toBeTrue()
        ->and($disk->exists('unrelated/notes.txt'))->toBeTrue()
        ->and(Storage::disk('public')->exists('avatars/me.jpg'))->toBeTrue()
        ->and($report['strayFiles'])->toBe(2);
});

test('unpacked sites go with their unused upload; folders of live sites stay', function () {
    [$workspace] = createCommentableCanvas();
    $disk = Storage::disk('local');
    $ws = $workspace->id;
    $liveRoot = "workspaces/{$ws}/sites/live";
    $deadRoot = "workspaces/{$ws}/sites/dead";
    $abandonedRoot = "workspaces/{$ws}/sites/abandoned";
    foreach ([$liveRoot, $deadRoot, $abandonedRoot] as $root) {
        $disk->put($root.'/index.html', '<p>x</p>');
    }
    $live = storedAsset($ws, attributes: ['metadata' => ['site' => ['root' => $liveRoot, 'entry' => 'index.html']]]);
    [, , $canvas] = createCommentableCanvas();
    $canvas->forceFill(['source_asset_id' => $live->id])->save();
    storedAsset($ws, attributes: ['metadata' => ['site' => ['root' => $deadRoot, 'entry' => 'index.html']]]);

    $report = pruneLater();

    expect($disk->exists($liveRoot.'/index.html'))->toBeTrue()
        ->and($disk->directoryExists($deadRoot))->toBeFalse()
        ->and($disk->directoryExists($abandonedRoot))->toBeFalse()
        ->and($report['siteFolders'])->toBe(1)
        ->and($report['orphanAssets'])->toBe(1);
});

test('a dry run reports without deleting, and the command logs counts only', function () {
    [$workspace] = createCommentableCanvas();
    $orphan = storedAsset($workspace->id);
    $this->travel(48)->hours();

    $this->artisan('canvascue:prune-storage', ['--dry-run' => true])
        ->expectsOutputToContain('Would remove 1 unused files')
        ->assertSuccessful();
    expect(stillThere($orphan))->toBeTrue();

    $this->artisan('canvascue:prune-storage')->expectsOutputToContain('Removed 1 unused files')->assertSuccessful();
    expect(stillThere($orphan))->toBeFalse();
});
