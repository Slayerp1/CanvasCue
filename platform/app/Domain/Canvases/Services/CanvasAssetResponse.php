<?php

namespace App\Domain\Canvases\Services;

use App\Models\Canvas;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Streams an image/PDF canvas's file with defensive headers, and describes it for the review page.
 */
class CanvasAssetResponse
{
    public function make(Canvas $canvas): StreamedResponse
    {
        $canvas->loadMissing('sourceAsset');
        $asset = $canvas->sourceAsset;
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
            'inline',
        );
    }

    /**
     * @return array{kind: string, url: string, name: string|null, width: int|null, height: int|null}|null
     */
    public function payload(Canvas $canvas, string $url): ?array
    {
        if (! $canvas->isAssetCanvas()) {
            return null;
        }

        $canvas->loadMissing('sourceAsset');

        return [
            'kind' => $canvas->type,
            'url' => $url,
            'name' => $canvas->sourceAsset?->original_name,
            'width' => data_get($canvas->sourceAsset?->metadata, 'width'),
            'height' => data_get($canvas->sourceAsset?->metadata, 'height'),
        ];
    }
}
