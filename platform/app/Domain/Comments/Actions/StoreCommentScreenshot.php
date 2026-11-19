<?php

namespace App\Domain\Comments\Actions;

use App\Models\Asset;
use App\Models\RenderJob;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Stores a renderer screenshot for a comment thread on the private disk, at a server-chosen path,
 * and links it to the thread. Any previous screenshot of the thread is removed.
 */
class StoreCommentScreenshot
{
    public const DISK = 'local';

    public function handle(RenderJob $job, UploadedFile $file): Asset
    {
        $thread = $job->commentThread()->firstOrFail();
        $path = "workspaces/{$job->workspace_id}/comment-screenshots/".Str::lower((string) Str::ulid()).'.jpg';
        Storage::disk(self::DISK)->putFileAs(dirname($path), $file, basename($path));

        try {
            return DB::transaction(function () use ($thread, $job, $file, $path): Asset {
                $previous = $thread->screenshotAsset;
                $asset = Asset::query()->create([
                    'workspace_id' => $job->workspace_id,
                    'uploaded_by_user_id' => null, // renderer system
                    'disk' => self::DISK,
                    'path' => $path,
                    'original_name' => 'comment-screenshot.jpg',
                    'mime_type' => 'image/jpeg',
                    'size_bytes' => $file->getSize(),
                    'checksum' => hash_file('sha256', $file->getRealPath()),
                ]);
                $thread->forceFill(['screenshot_asset_id' => $asset->id])->save();

                if ($previous !== null) {
                    $previousPath = $previous->path;
                    $previous->forceDelete();
                    DB::afterCommit(fn () => Storage::disk(self::DISK)->delete($previousPath));
                }

                return $asset;
            });
        } catch (\Throwable $exception) {
            Storage::disk(self::DISK)->delete($path);

            throw $exception;
        }
    }
}
