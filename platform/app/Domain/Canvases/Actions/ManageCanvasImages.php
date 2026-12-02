<?php

namespace App\Domain\Canvases\Actions;

use App\Domain\Activity\Actions\RecordActivity;
use App\Models\Asset;
use App\Models\Canvas;
use App\Models\CanvasImage;
use App\Models\CanvasVersion;
use App\Models\CommentThread;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The images of an image canvas (ADR-009). Images belong to a version; only the latest version's list
 * can change. The first image always has the anchor path "/", so single-image canvases are unchanged.
 */
class ManageCanvasImages
{
    public function __construct(
        private readonly StoreCanvasSourceFile $storeSourceFile,
        private readonly RecordActivity $recordActivity,
    ) {}

    public function latestVersion(Canvas $canvas): ?CanvasVersion
    {
        return $canvas->versions()->orderByDesc('version_number')->first();
    }

    /**
     * Gives a new version its image list: a copy of the previous version's list (same anchor paths),
     * or, for a brand-new canvas, one row for the canvas's file. A replacement file replaces the first.
     */
    public function seedVersion(Canvas $canvas, CanvasVersion $version, ?Asset $replacementForFirst = null): void
    {
        if ($canvas->type !== Canvas::TYPE_IMAGE) {
            return;
        }

        $previous = $canvas->versions()
            ->where('version_number', '<', $version->version_number)
            ->orderByDesc('version_number')
            ->first();
        $rows = $previous ? $previous->images()->get() : collect();

        if ($rows->isEmpty()) {
            $assetId = $replacementForFirst?->id ?? $canvas->source_asset_id;
            if ($assetId === null) {
                return;
            }
            $this->createRow($canvas, $version, 0, $assetId, CanvasImage::FIRST_PATH, Asset::query()->whereKey($assetId)->value('original_name'));

            return;
        }

        foreach ($rows as $index => $row) {
            $replace = $index === 0 && $replacementForFirst !== null;
            $this->createRow(
                $canvas,
                $version,
                $row->position,
                $replace ? $replacementForFirst->id : $row->source_asset_id,
                $row->anchor_path,
                $replace ? $replacementForFirst->original_name : $row->name,
            );
        }
    }

    /**
     * @param  list<UploadedFile>  $files
     * @return list<CanvasImage>
     */
    public function add(Canvas $canvas, User $actor, array $files): array
    {
        $this->assertImageCanvas($canvas);
        $version = $this->latestVersion($canvas) ?? throw ValidationException::withMessages(['files' => 'This canvas has no version yet.']);

        if ($version->images()->count() + count($files) > CanvasImage::MAX_PER_CANVAS) {
            throw ValidationException::withMessages(['files' => 'A canvas can hold up to '.CanvasImage::MAX_PER_CANVAS.' images.']);
        }

        $assets = [];
        try {
            foreach ($files as $file) {
                $assets[] = $this->storeSourceFile->handle($canvas->workspace_id, $actor, $file, Canvas::TYPE_IMAGE)['asset'];
            }

            return DB::transaction(function () use ($canvas, $version, $actor, $assets): array {
                CanvasVersion::query()->lockForUpdate()->findOrFail($version->id);
                $position = (int) ($version->images()->max('position') ?? -1);
                $created = [];
                foreach ($assets as $asset) {
                    $position++;
                    $created[] = $this->createRow($canvas, $version, $position, $asset->id, $position === 0 ? CanvasImage::FIRST_PATH : null, $asset->original_name);
                }
                $this->recordActivity->handle($canvas->workspace_id, $actor, $canvas, 'canvas.images_added', [
                    'canvas_public_id' => $canvas->public_id,
                    'count' => count($created),
                ]);

                return $created;
            });
        } catch (\Throwable $exception) {
            foreach ($assets as $asset) {
                $this->storeSourceFile->discard($asset);
            }

            throw $exception;
        }
    }

    /** Swaps the file only: the image keeps its anchor path, so its comments stay where they were. */
    public function replace(Canvas $canvas, CanvasImage $image, User $actor, UploadedFile $file): CanvasImage
    {
        $this->assertEditable($canvas, $image);
        $asset = $this->storeSourceFile->handle($canvas->workspace_id, $actor, $file, Canvas::TYPE_IMAGE)['asset'];

        try {
            DB::transaction(function () use ($canvas, $image, $actor, $asset): void {
                $image->forceFill(['source_asset_id' => $asset->id, 'name' => $asset->original_name])->save();
                $this->syncCanvasFirstImage($canvas, $image->version);
                $this->recordActivity->handle($canvas->workspace_id, $actor, $canvas, 'canvas.image_replaced', [
                    'canvas_public_id' => $canvas->public_id,
                    'image_public_id' => $image->public_id,
                ]);
            });
        } catch (\Throwable $exception) {
            $this->storeSourceFile->discard($asset);

            throw $exception;
        }

        return $image->refresh();
    }

    public function rename(Canvas $canvas, CanvasImage $image, string $name): CanvasImage
    {
        $this->assertEditable($canvas, $image);
        $image->forceFill(['name' => mb_substr(trim($name), 0, 200) ?: null])->save();

        return $image;
    }

    /** @param  list<string>  $order  every image's public id, in the new order */
    public function reorder(Canvas $canvas, User $actor, array $order): void
    {
        $this->assertImageCanvas($canvas);
        $version = $this->latestVersion($canvas);
        $images = $version?->images()->get() ?? collect();
        $ids = $images->pluck('public_id')->all();

        if (count($order) !== count($ids) || array_diff($ids, $order) !== [] || count(array_unique($order)) !== count($order)) {
            throw ValidationException::withMessages(['order' => 'List every image of the canvas exactly once.']);
        }

        DB::transaction(function () use ($canvas, $version, $images, $order, $actor): void {
            $byId = $images->keyBy('public_id');
            // Two passes avoid clashing positions while rows move.
            foreach ($order as $index => $id) {
                $byId[$id]->forceFill(['position' => 1000 + $index])->save();
            }
            foreach ($order as $index => $id) {
                $byId[$id]->forceFill(['position' => $index])->save();
            }
            $this->syncCanvasFirstImage($canvas, $version);
            $this->recordActivity->handle($canvas->workspace_id, $actor, $canvas, 'canvas.images_reordered', ['canvas_public_id' => $canvas->public_id]);
        });
    }

    public function delete(Canvas $canvas, CanvasImage $image, User $actor): void
    {
        $this->assertEditable($canvas, $image);
        $version = $image->version;

        if ($version->images()->count() <= 1) {
            throw ValidationException::withMessages(['image' => 'A canvas needs at least one image.']);
        }
        $hasComments = CommentThread::query()
            ->where('canvas_id', $canvas->id)
            ->where('canvas_version_id', $version->id)
            ->where('anchor->route->path', $image->anchor_path)
            ->exists();
        if ($hasComments) {
            throw ValidationException::withMessages(['image' => 'This image has comments. Delete its comments first, then remove the image.']);
        }

        DB::transaction(function () use ($canvas, $image, $version, $actor): void {
            $image->delete();
            $version->images()->get()->each(fn (CanvasImage $row, int $index) => $row->forceFill(['position' => $index])->save());
            $this->syncCanvasFirstImage($canvas, $version);
            $this->recordActivity->handle($canvas->workspace_id, $actor, $canvas, 'canvas.image_deleted', [
                'canvas_public_id' => $canvas->public_id,
                'image_public_id' => $image->public_id,
            ]);
        });
    }

    private function createRow(Canvas $canvas, CanvasVersion $version, int $position, int $assetId, ?string $anchorPath, ?string $name): CanvasImage
    {
        return CanvasImage::query()->create([
            'workspace_id' => $canvas->workspace_id,
            'canvas_id' => $canvas->id,
            'canvas_version_id' => $version->id,
            'position' => $position,
            'source_asset_id' => $assetId,
            'anchor_path' => $anchorPath,
            'name' => $name !== null ? mb_substr($name, 0, 200) : null,
        ]);
    }

    /** The canvas's own file and thumbnail follow the first image of the latest version. */
    private function syncCanvasFirstImage(Canvas $canvas, CanvasVersion $version): void
    {
        $first = $version->images()->first();
        if ($first === null) {
            return;
        }
        $canvas->forceFill(['source_asset_id' => $first->source_asset_id, 'thumbnail_asset_id' => $first->source_asset_id])->save();
        $version->forceFill(['source_asset_id' => $first->source_asset_id])->save();
    }

    private function assertImageCanvas(Canvas $canvas): void
    {
        abort_unless($canvas->type === Canvas::TYPE_IMAGE, 404);
    }

    private function assertEditable(Canvas $canvas, CanvasImage $image): void
    {
        $this->assertImageCanvas($canvas);
        abort_unless($image->canvas_id === $canvas->id, 404);
        if ($image->canvas_version_id !== $this->latestVersion($canvas)?->id) {
            throw ValidationException::withMessages(['image' => 'Only the latest version\'s images can change.']);
        }
    }
}
