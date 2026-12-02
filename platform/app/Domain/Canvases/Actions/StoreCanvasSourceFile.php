<?php

namespace App\Domain\Canvases\Actions;

use App\Domain\Canvases\Email\EmlParser;
use App\Models\Asset;
use App\Models\Canvas;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Stores an image/PDF canvas file on the private disk. The canvas type comes from the sniffed
 * content, never the name. Callers that fail later must call discard() to remove the file and row.
 */
class StoreCanvasSourceFile
{
    public const DISK = 'local';

    private const EXTENSIONS = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/gif' => 'gif', 'image/webp' => 'webp', 'application/pdf' => 'pdf', 'message/rfc822' => 'eml'];

    public function __construct(private readonly EmlParser $emlParser) {}

    /**
     * @return array{asset: Asset, type: string}
     */
    public function handle(int $workspaceId, ?User $uploader, UploadedFile $file, ?string $requiredType = null): array
    {
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath());
        // Saved emails often sniff as plain text; they count as email only if the content reads as one.
        if ($mime === 'message/rfc822' || (in_array($mime, ['text/plain', 'application/octet-stream'], true) && strtolower($file->getClientOriginalExtension()) === 'eml')) {
            $mime = $this->emlParser->looksLikeEmail((string) file_get_contents($file->getRealPath(), false, null, 0, 65536)) ? 'message/rfc822' : $mime;
        }
        $type = Canvas::ASSET_MIME_TYPES[$mime] ?? null;
        if ($type === null) {
            throw ValidationException::withMessages(['file' => 'Upload a PNG, JPEG, GIF or WebP image, a PDF, or a saved email (.eml).']);
        }
        if ($requiredType !== null && $type !== $requiredType) {
            throw ValidationException::withMessages(['file' => match ($requiredType) {
                Canvas::TYPE_PDF => 'This canvas needs a PDF.',
                Canvas::TYPE_EMAIL => 'This canvas needs a saved email (.eml).',
                default => 'This canvas needs an image.',
            }]);
        }

        $metadata = [];
        if ($type === Canvas::TYPE_IMAGE) {
            $size = @getimagesize($file->getRealPath());
            if ($size === false || $size[0] < 1 || $size[1] < 1) {
                throw ValidationException::withMessages(['file' => 'This image could not be read.']);
            }
            $metadata = ['width' => (int) $size[0], 'height' => (int) $size[1]];
        }

        $extension = self::EXTENSIONS[$mime];
        $path = "workspaces/{$workspaceId}/canvas-assets/".Str::lower((string) Str::ulid()).'.'.$extension;
        Storage::disk(self::DISK)->putFileAs(dirname($path), $file, basename($path));

        try {
            $asset = Asset::query()->create([
                'workspace_id' => $workspaceId,
                'uploaded_by_user_id' => $uploader?->id,
                'disk' => self::DISK,
                'path' => $path,
                'original_name' => Str::limit(trim($file->getClientOriginalName()) ?: "upload.{$extension}", 200, ''),
                'mime_type' => $mime,
                'size_bytes' => $file->getSize(),
                'checksum' => hash_file('sha256', $file->getRealPath()),
                'metadata' => $metadata,
            ]);
        } catch (\Throwable $exception) {
            Storage::disk(self::DISK)->delete($path);

            throw $exception;
        }

        return ['asset' => $asset, 'type' => $type];
    }

    public function discard(Asset $asset): void
    {
        Storage::disk($asset->disk)->delete($asset->path);
        $asset->forceDelete();
    }
}
