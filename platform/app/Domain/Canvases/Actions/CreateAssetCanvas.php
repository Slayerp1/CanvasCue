<?php

namespace App\Domain\Canvases\Actions;

use App\Domain\Activity\Actions\RecordActivity;
use App\Domain\Analytics\Actions\RecordProductAnalyticsEvent;
use App\Domain\Analytics\Enums\ProductAnalyticsEventName;
use App\Domain\Canvases\Services\QuotaService;
use App\Models\Asset;
use App\Models\Canvas;
use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Creates an image or PDF canvas from an upload. The type comes from the file's sniffed content,
 * never its name; the file lives on the private disk and is only served through authorized routes.
 */
class CreateAssetCanvas
{
    public const DISK = 'local';

    public function __construct(
        private readonly CreateCanvasVersion $createCanvasVersion,
        private readonly QuotaService $quotaService,
        private readonly RecordActivity $recordActivity,
        private readonly RecordProductAnalyticsEvent $recordAnalytics,
    ) {}

    public function handle(Workspace $workspace, User $creator, UploadedFile $file, ?string $title = null, ?Project $project = null): Canvas
    {
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath());
        $type = Canvas::ASSET_MIME_TYPES[$mime] ?? null;
        if ($type === null) {
            throw ValidationException::withMessages(['file' => 'Upload a PNG, JPEG, GIF or WebP image, or a PDF.']);
        }

        $metadata = $type === Canvas::TYPE_IMAGE ? $this->imageMetadata($file) : [];
        $extension = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/gif' => 'gif', 'image/webp' => 'webp', 'application/pdf' => 'pdf'][$mime];
        $path = "workspaces/{$workspace->id}/canvas-assets/".Str::lower((string) Str::ulid()).'.'.$extension;
        $originalName = Str::limit(trim($file->getClientOriginalName()) ?: "upload.{$extension}", 200, '');
        $canvasTitle = $title ?: (pathinfo($originalName, PATHINFO_FILENAME) ?: Str::upper($extension));

        Storage::disk(self::DISK)->putFileAs(dirname($path), $file, basename($path));

        try {
            $canvas = DB::transaction(function () use ($workspace, $creator, $file, $project, $type, $mime, $path, $originalName, $canvasTitle, $metadata): Canvas {
                $this->quotaService->reserveCanvas($workspace);

                $asset = Asset::query()->create([
                    'workspace_id' => $workspace->id,
                    'uploaded_by_user_id' => $creator->id,
                    'disk' => self::DISK,
                    'path' => $path,
                    'original_name' => $originalName,
                    'mime_type' => $mime,
                    'size_bytes' => $file->getSize(),
                    'checksum' => hash_file('sha256', $file->getRealPath()),
                    'metadata' => $metadata,
                ]);

                $canvas = Canvas::create([
                    'workspace_id' => $workspace->id,
                    'project_id' => $project?->id,
                    'created_by_user_id' => $creator->id,
                    'type' => $type,
                    'title' => Str::limit($canvasTitle, 160, ''),
                    // Asset canvases have no website; URL columns stay empty.
                    'source_url' => '',
                    'normalized_url' => '',
                    'source_asset_id' => $asset->id,
                    // Images double as their own dashboard thumbnail.
                    'thumbnail_asset_id' => $type === Canvas::TYPE_IMAGE ? $asset->id : null,
                    'status' => Canvas::STATUS_ACTIVE,
                    'guest_access_mode' => Canvas::GUEST_ACCESS_DISABLED,
                    'guest_commenting_enabled' => false,
                    'settings' => [],
                ]);

                $this->createCanvasVersion->execute($canvas, $creator, recordActivity: false);
                $this->recordActivity->handle($workspace->id, $creator, $canvas, 'canvas.created', ['canvas_public_id' => $canvas->public_id]);

                return $canvas;
            });
        } catch (\Throwable $exception) {
            Storage::disk(self::DISK)->delete($path);

            throw $exception;
        }

        $this->recordAnalytics->recordBestEffort($workspace, $creator, ProductAnalyticsEventName::CanvasCreated, ['canvas_type' => $type]);

        return $canvas;
    }

    /** @return array{width?: int, height?: int} */
    private function imageMetadata(UploadedFile $file): array
    {
        $size = @getimagesize($file->getRealPath());
        if ($size === false || $size[0] < 1 || $size[1] < 1) {
            throw ValidationException::withMessages(['file' => 'This image could not be read.']);
        }

        return ['width' => (int) $size[0], 'height' => (int) $size[1]];
    }
}
