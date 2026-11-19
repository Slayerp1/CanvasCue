<?php

namespace App\Domain\Canvases\Services;

use App\Models\Canvas;
use App\Models\CanvasVersion;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Streams an image/PDF canvas's file with defensive headers, and describes it for the review page.
 */
class CanvasAssetResponse
{
    /**
     * @param  int|null  $versionNumber  Serve that version's file; defaults to the canvas's current file.
     */
    public function make(Canvas $canvas, ?int $versionNumber = null, bool $download = false): StreamedResponse
    {
        $canvas->loadMissing('sourceAsset');
        $asset = $canvas->sourceAsset;
        if ($versionNumber !== null) {
            $version = $canvas->versions()->where('version_number', $versionNumber)->first();
            abort_if($version === null, 404);
            $asset = $version->sourceAsset ?? $asset;
        }
        abort_if(! $canvas->isAssetCanvas() || $asset === null || ! Storage::disk($asset->disk)->exists($asset->path), 404);
        abort_unless(array_key_exists((string) $asset->mime_type, Canvas::ASSET_MIME_TYPES), 404);

        return Storage::disk($asset->disk)->response(
            $asset->path,
            $asset->original_name ?: 'canvas',
            [
                'Content-Type' => $asset->mime_type,
                'X-Content-Type-Options' => 'nosniff',
                'Content-Security-Policy' => "default-src 'none'; img-src 'self' data:; style-src 'unsafe-inline'; sandbox",
                'Cache-Control' => 'private, max-age=3600',
                'Referrer-Policy' => 'no-referrer',
                'Cross-Origin-Resource-Policy' => 'same-origin',
            ],
            $download ? 'attachment' : 'inline',
        );
    }

    /** The canvas's private dashboard thumbnail (image canvases: the image itself; PDFs: page 1). */
    public function thumbnail(Canvas $canvas): StreamedResponse
    {
        $canvas->loadMissing('thumbnailAsset');
        $asset = $canvas->thumbnailAsset;
        abort_if($asset === null || $asset->disk === 'public' || ! Storage::disk($asset->disk)->exists($asset->path), 404);
        abort_unless(in_array($asset->mime_type, ['image/png', 'image/jpeg', 'image/gif', 'image/webp'], true), 404);

        return Storage::disk($asset->disk)->response($asset->path, 'thumbnail', [
            'Content-Type' => $asset->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => 'private, max-age=3600',
            'Referrer-Policy' => 'no-referrer',
            'Cross-Origin-Resource-Policy' => 'same-origin',
        ], 'inline');
    }

    /**
     * @return array{kind: string, url: string, name: string|null, width: int|null, height: int|null}|null
     */
    public function payload(Canvas $canvas, string $url, ?CanvasVersion $version = null, bool $downloadable = true): ?array
    {
        if (! $canvas->isAssetCanvas()) {
            return null;
        }

        $canvas->loadMissing('sourceAsset');
        $asset = $version?->sourceAsset ?? $canvas->sourceAsset;
        $isCurrent = $asset?->id === $canvas->source_asset_id;

        return [
            'kind' => $canvas->type,
            'url' => $version !== null ? $url.'?version='.$version->version_number : $url,
            // "Download original": always for members; for guests only when the workspace allows it.
            'downloadUrl' => $downloadable ? $url.'?'.http_build_query(array_filter(['version' => $version?->version_number, 'download' => 1])) : null,
            'name' => $asset?->original_name,
            'width' => data_get($asset?->metadata, 'width'),
            'height' => data_get($asset?->metadata, 'height'),
            // Only the current file's page 1 may become the dashboard thumbnail.
            'hasThumbnail' => $canvas->thumbnail_asset_id !== null || ! $isCurrent,
        ];
    }
}
