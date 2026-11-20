<?php

namespace App\Domain\Canvases\Services;

use App\Domain\Canvases\Email\EmailRenderer;
use App\Models\Asset;
use App\Models\Canvas;
use App\Models\CanvasImage;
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
    public function make(Canvas $canvas, ?int $versionNumber = null, bool $download = false, ?string $imageId = null): StreamedResponse
    {
        $canvas->loadMissing('sourceAsset');
        $asset = $canvas->sourceAsset;
        if ($versionNumber !== null) {
            $version = $canvas->versions()->where('version_number', $versionNumber)->first();
            abort_if($version === null, 404);
            $asset = $version->sourceAsset ?? $asset;
        }
        // One image of a multi-image canvas (ADR-009); ids from other canvases are not found.
        if ($imageId !== null) {
            $image = CanvasImage::query()->where('canvas_id', $canvas->id)->where('public_id', $imageId)->with('sourceAsset')->first();
            abort_if($image === null, 404);
            $asset = $image->sourceAsset;
        }
        abort_if(! $canvas->isAssetCanvas() || $asset === null || ! Storage::disk($asset->disk)->exists($asset->path), 404);
        abort_unless(array_key_exists((string) $asset->mime_type, Canvas::ASSET_MIME_TYPES), 404);

        // Email canvases (ADR-010): the sanitized rendering, unless the original .eml is being downloaded.
        if ($canvas->type === Canvas::TYPE_EMAIL && ! $download) {
            $document = app(EmailRenderer::class)->render($asset)['document'];

            return new StreamedResponse(function () use ($document): void {
                echo $document;
            }, 200, [
                'Content-Type' => 'text/html; charset=UTF-8',
                'X-Content-Type-Options' => 'nosniff',
                // No scripts and no network at all; allow-same-origin only lets the review page measure the height.
                'Content-Security-Policy' => "default-src 'none'; img-src data:; style-src 'unsafe-inline'; font-src data:; base-uri 'none'; form-action 'none'; frame-ancestors 'self'; sandbox allow-same-origin allow-popups allow-popups-to-escape-sandbox",
                'Cache-Control' => 'private, max-age=3600',
                'Referrer-Policy' => 'no-referrer',
                'Cross-Origin-Resource-Policy' => 'same-origin',
            ]);
        }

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
            'images' => $canvas->type === Canvas::TYPE_IMAGE ? $this->images($canvas, $url, $version, $downloadable) : [],
            'email' => $canvas->type === Canvas::TYPE_EMAIL && $asset !== null ? $this->email($asset) : null,
        ];
    }

    /**
     * Header details shown above an email canvas. Only the sender, never recipients (ADR-010).
     *
     * @return array{subject: string, fromName: ?string, fromAddress: ?string, date: ?string, blockedImages: int, plainText: bool, width: int}
     */
    private function email(Asset $asset): array
    {
        $rendered = app(EmailRenderer::class)->render($asset);
        unset($rendered['document']);

        return [...$rendered, 'width' => EmailRenderer::WIDTH];
    }

    /**
     * The images of an image canvas for one version (the latest when none is given), in order.
     *
     * @return list<array{id: string, name: string|null, path: string, url: string, downloadUrl: string|null, width: int|null, height: int|null}>
     */
    private function images(Canvas $canvas, string $url, ?CanvasVersion $version, bool $downloadable): array
    {
        $version ??= $canvas->versions()->orderByDesc('version_number')->first();
        if ($version === null) {
            return [];
        }

        return $version->images()->with('sourceAsset')->get()->map(function (CanvasImage $image) use ($url, $version, $downloadable): array {
            $query = ['image' => $image->public_id, 'version' => $version->version_number];

            return [
                'id' => $image->public_id,
                'name' => $image->name ?? $image->sourceAsset?->original_name,
                'path' => $image->anchor_path,
                // The timestamp busts the browser cache after "Replace" (never an internal id).
                'url' => $url.'?'.http_build_query([...$query, 't' => $image->updated_at?->timestamp]),
                'downloadUrl' => $downloadable ? $url.'?'.http_build_query([...$query, 'download' => 1]) : null,
                'width' => data_get($image->sourceAsset?->metadata, 'width'),
                'height' => data_get($image->sourceAsset?->metadata, 'height'),
            ];
        })->all();
    }
}
