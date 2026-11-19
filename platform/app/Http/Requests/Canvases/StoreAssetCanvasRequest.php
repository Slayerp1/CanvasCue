<?php

namespace App\Http\Requests\Canvases;

use App\Models\Canvas;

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
                'mimetypes:'.implode(',', array_keys(Canvas::ASSET_MIME_TYPES)),
            ],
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
            'file.mimetypes' => 'Upload a PNG, JPEG, GIF or WebP image, or a PDF.',
            'file.max' => 'Files can be up to 25 MB.',
        ];
    }
}
