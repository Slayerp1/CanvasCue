<?php

namespace App\Domain\Canvases\Actions;

use App\Models\Asset;
use App\Models\Canvas;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Stores a dashboard thumbnail for a PDF canvas (page 1, rendered in the reviewer's browser).
 * The image is content-sniffed, size-checked and kept on the private disk.
 */
class StoreCanvasThumbnail
{
    public const DISK = 'local';

    public const MAX_KILOBYTES = 2048;

    public function handle(Canvas $canvas, UploadedFile $file): Asset
    {
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath());
        $extension = ['image/jpeg' => 'jpg', 'image/png' => 'png'][$mime] ?? null;
        $size = @getimagesize($file->getRealPath());
        if ($extension === null || $size === false || $size[0] < 1 || $size[1] < 1 || $size[0] > 4000 || $size[1] > 4000) {
            throw ValidationException::withMessages(['thumbnail' => 'The thumbnail must be a JPEG or PNG image.']);
        }

        $path = "workspaces/{$canvas->workspace_id}/canvas-thumbnails/".Str::lower((string) Str::ulid()).'.'.$extension;
        Storage::disk(self::DISK)->putFileAs(dirname($path), $file, basename($path));

        try {
            return DB::transaction(function () use ($canvas, $file, $mime, $path, $size): Asset {
                $previous = $canvas->thumbnail_asset_id !== $canvas->source_asset_id ? $canvas->thumbnailAsset : null;
                $asset = Asset::query()->create([
                    'workspace_id' => $canvas->workspace_id,
                    'uploaded_by_user_id' => null,
                    'disk' => self::DISK,
                    'path' => $path,
                    'original_name' => 'thumbnail.'.pathinfo($path, PATHINFO_EXTENSION),
                    'mime_type' => $mime,
                    'size_bytes' => $file->getSize(),
                    'checksum' => hash_file('sha256', $file->getRealPath()),
                    'metadata' => ['width' => (int) $size[0], 'height' => (int) $size[1]],
                ]);
                $canvas->forceFill(['thumbnail_asset_id' => $asset->id])->save();

                if ($previous !== null && $previous->disk === self::DISK) {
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
