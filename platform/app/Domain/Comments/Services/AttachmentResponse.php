<?php

namespace App\Domain\Comments\Services;

use App\Models\Asset;
use App\Models\CommentAttachment;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Streams an attachment with defensive headers. Images are shown inline; everything else downloads.
 */
class AttachmentResponse
{
    public function make(CommentAttachment $attachment): StreamedResponse
    {
        $asset = $attachment->asset;
        abort_if($asset === null || ! Storage::disk($asset->disk)->exists($asset->path), 404);

        $mime = in_array($asset->mime_type, CommentAttachment::ALLOWED_MIME_TYPES, true) ? $asset->mime_type : 'application/octet-stream';
        $inline = str_starts_with($mime, 'image/');

        return Storage::disk($asset->disk)->response(
            $asset->path,
            $asset->original_name ?: 'attachment',
            [
                'Content-Type' => $mime,
                'X-Content-Type-Options' => 'nosniff',
                'Content-Security-Policy' => "default-src 'none'; img-src 'self' data:; style-src 'unsafe-inline'; sandbox",
                'Cache-Control' => 'private, max-age=300',
                'Referrer-Policy' => 'no-referrer',
            ],
            $inline ? 'inline' : 'attachment',
        );
    }

    /** Streams a renderer-captured comment screenshot (always a JPEG on the private disk). */
    public function screenshot(?Asset $asset): StreamedResponse
    {
        abort_if($asset === null || ! Storage::disk($asset->disk)->exists($asset->path), 404);

        return Storage::disk($asset->disk)->response($asset->path, 'comment-screenshot.jpg', [
            'Content-Type' => 'image/jpeg',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => 'private, max-age=3600',
            'Referrer-Policy' => 'no-referrer',
        ], 'inline');
    }
}
