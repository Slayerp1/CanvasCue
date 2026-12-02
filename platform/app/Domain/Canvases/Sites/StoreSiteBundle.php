<?php

namespace App\Domain\Canvases\Sites;

use App\Domain\Canvases\Services\ReviewProxyOrigin;
use App\Models\Asset;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Keeps the uploaded .zip/.html as a private asset and unpacks it for serving (ADR-011). The bundle's
 * directory and entry page are recorded on the asset, so every version points at its own files.
 */
class StoreSiteBundle
{
    public function __construct(
        private readonly SiteBundleImporter $importer,
        private readonly ReviewProxyOrigin $proxyOrigin,
    ) {}

    public static function isSiteUpload(UploadedFile $file): bool
    {
        return in_array(strtolower($file->getClientOriginalExtension()), ['zip', 'html', 'htm'], true);
    }

    public function handle(int $workspaceId, ?User $uploader, UploadedFile $file): Asset
    {
        if (! $this->proxyOrigin->enabled()) {
            throw ValidationException::withMessages(['file' => 'Uploaded sites need the review proxy domain (CANVASCUE_PROXY_DOMAIN). Ask your administrator to set it up.']);
        }
        if (! self::isSiteUpload($file)) {
            throw ValidationException::withMessages(['file' => 'Upload a .zip of your site, or a single .html file.']);
        }

        $bundle = $this->importer->import($workspaceId, $file);
        $extension = strtolower($file->getClientOriginalExtension()) === 'zip' ? 'zip' : 'html';
        $path = "workspaces/{$workspaceId}/canvas-assets/".Str::lower((string) Str::ulid()).'.'.$extension;

        try {
            Storage::disk(SiteBundleImporter::DISK)->putFileAs(dirname($path), $file, basename($path));

            return Asset::query()->create([
                'workspace_id' => $workspaceId,
                'uploaded_by_user_id' => $uploader?->id,
                'disk' => SiteBundleImporter::DISK,
                'path' => $path,
                'original_name' => Str::limit(trim($file->getClientOriginalName()) ?: "site.{$extension}", 200, ''),
                'mime_type' => $extension === 'zip' ? 'application/zip' : 'text/html',
                'size_bytes' => $file->getSize(),
                'checksum' => hash_file('sha256', $file->getRealPath()),
                'metadata' => ['site' => $bundle],
            ]);
        } catch (\Throwable $exception) {
            $this->importer->discard($bundle['root']);
            Storage::disk(SiteBundleImporter::DISK)->delete($path);

            throw $exception;
        }
    }

    public function discard(Asset $asset): void
    {
        $root = data_get($asset->metadata, 'site.root');
        if (is_string($root) && $root !== '') {
            $this->importer->discard($root);
        }
        Storage::disk($asset->disk)->delete($asset->path);
        $asset->forceDelete();
    }
}
