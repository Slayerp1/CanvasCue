<?php

namespace App\Http\Requests\Canvases;

use App\Models\Canvas;
use App\Models\CanvasImage;

/**
 * Upload for an image or PDF canvas. Authorization is shared with website canvas creation.
 */
class StoreAssetCanvasRequest extends StoreCanvasRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['nullable', 'string', 'max:160'],
            'file' => [
                'required',
                'file',
                'max:'.Canvas::ASSET_MAX_KILOBYTES,
                // Saved emails may sniff as text/plain or octet-stream; the content check happens on store.
                // Saved emails may sniff as text/plain or octet-stream; the content check happens on store.
                // Sites (ADR-011) are .zip or .html; the importer checks every entry.
                'mimetypes:'.implode(',', [...array_keys(Canvas::ASSET_MIME_TYPES), 'text/plain', 'application/octet-stream', 'application/zip', 'application/x-zip-compressed', 'text/html']),
            ],
            // Further images for a multi-image canvas (ADR-009); only when the main file is an image.
            'more_images' => ['nullable', 'array', 'max:'.(CanvasImage::MAX_PER_UPLOAD - 1)],
            'more_images.*' => ['file', 'max:'.Canvas::ASSET_MAX_KILOBYTES, 'mimetypes:image/png,image/jpeg,image/gif,image/webp'],
            // Optional page-1 preview for PDFs, rendered in the uploader's browser.
            'thumbnail' => ['nullable', 'file', 'max:2048', 'mimetypes:image/jpeg,image/png'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.mimetypes' => 'Upload images, a PDF, a saved email (.eml), or a site (.zip or .html).',
            'file.max' => 'Files can be up to 25 MB.',
            'more_images.*.mimetypes' => 'Add PNG, JPEG, GIF or WebP images only.',
            'more_images.*.max' => 'Images can be up to 25 MB each.',
            'more_images.max' => 'Upload up to '.CanvasImage::MAX_PER_UPLOAD.' images at a time.',
        ];
    }
}
