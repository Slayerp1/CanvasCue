<?php

namespace App\Domain\Canvases\Actions;

use App\Domain\Activity\Actions\RecordActivity;
use App\Models\Asset;
use App\Models\Canvas;
use App\Models\CanvasVersion;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class CreateCanvasVersion
{
    public function __construct(
        private readonly RecordActivity $recordActivity,
        private readonly ManageCanvasImages $images,
    ) {}

    /**
     * @param  Asset|null  $sourceAsset  Replacement file for an image/PDF canvas; becomes the canvas's current file.
     */
    public function execute(Canvas $canvas, User $actor, bool $recordActivity = true, ?Asset $sourceAsset = null, ?string $name = null): CanvasVersion
    {
        return DB::transaction(function () use ($canvas, $actor, $recordActivity, $sourceAsset, $name): CanvasVersion {
            Canvas::query()->lockForUpdate()->findOrFail($canvas->getKey());
            $latestVersion = $canvas->versions()->max('version_number') ?? 0;

            $version = $canvas->versions()->create([
                'workspace_id' => $canvas->workspace_id,
                'project_id' => $canvas->project_id,
                'version_number' => $latestVersion + 1,
                'name' => $name !== null && trim($name) !== '' ? mb_substr(trim($name), 0, 120) : null,
                'created_by_user_id' => $actor->id,
                'source_url' => $canvas->source_url,
                'normalized_url' => $canvas->normalized_url,
                'source_asset_id' => $sourceAsset?->id ?? $canvas->source_asset_id,
                'status' => Canvas::STATUS_ACTIVE,
            ]);

            // Image canvases: the new version starts with the previous version's images (ADR-009).
            $this->images->seedVersion($canvas, $version, $sourceAsset);

            // A new version is a new review round: reopen the canvas so reviewers can decide again.
            // Earlier decisions stay attached to their own version.
            if ($canvas->status === Canvas::STATUS_REVIEW_FINISHED) {
                $canvas->forceFill(['status' => Canvas::STATUS_ACTIVE, 'review_finished_at' => null])->save();
            }

            if ($sourceAsset !== null) {
                $oldThumbnail = $canvas->type === Canvas::TYPE_PDF ? $canvas->thumbnailAsset : null;
                $canvas->forceFill([
                    'source_asset_id' => $sourceAsset->id,
                    // Images are their own thumbnail; a PDF's page-1 thumbnail is regenerated from the new file.
                    'thumbnail_asset_id' => $canvas->type === Canvas::TYPE_IMAGE ? $sourceAsset->id : null,
                ])->save();

                // The old PDF's page-1 thumbnail no longer matches; remove it (it is never a version's file).
                if ($oldThumbnail !== null && $oldThumbnail->disk !== 'public') {
                    $path = $oldThumbnail->path;
                    $disk = $oldThumbnail->disk;
                    $oldThumbnail->forceDelete();
                    DB::afterCommit(fn () => Storage::disk($disk)->delete($path));
                }
            }

            if ($recordActivity) {
                $this->recordActivity->handle(
                    $canvas->workspace_id,
                    $actor,
                    $version,
                    'canvas.version_created',
                    [
                        'canvas_public_id' => $canvas->public_id,
                        'version_public_id' => $version->public_id,
                        'version_number' => $version->version_number,
                    ],
                );
            }

            return $version;
        });
    }
}
