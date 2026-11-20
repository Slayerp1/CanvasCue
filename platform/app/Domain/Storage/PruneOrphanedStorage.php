<?php

namespace App\Domain\Storage;

use App\Models\Asset;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Removes stored files that nothing uses any more: files of deleted versions, replaced images,
 * unpacked sites and abandoned uploads.
 *
 * Safety rules:
 * - An asset is in use while any canvas (including deleted ones), version, image, thread screenshot or
 *   comment attachment points at it. Deleted canvases keep their files: removing those is a retention
 *   decision, not clean-up.
 * - Nothing younger than the grace period is touched, so uploads in progress are safe.
 * - A file is only deleted when no remaining asset row has the same disk and path (website thumbnails
 *   reuse one path for every refresh).
 * - The file scan covers only the folders CanvasCue writes to; anything else on the disk is ignored.
 */
class PruneOrphanedStorage
{
    /** Folders under workspaces/{id}/ that hold files owned by asset rows. */
    private const LOCAL_FOLDERS = ['canvas-assets', 'canvas-thumbnails', 'comment-screenshots', 'comment-attachments'];

    /**
     * @return array{orphanAssets: int, rowsOnly: int, strayFiles: int, siteFolders: int, bytes: int}
     */
    public function handle(int $graceHours = 24, bool $dryRun = false): array
    {
        $cutoff = now()->subHours(max(1, $graceHours));
        $report = ['orphanAssets' => 0, 'rowsOnly' => 0, 'strayFiles' => 0, 'siteFolders' => 0, 'bytes' => 0];

        $this->pruneOrphanAssets($cutoff, $dryRun, $report);
        $this->pruneStrayFiles($cutoff, $dryRun, $report);
        $this->pruneSiteFolders($cutoff, $dryRun, $report);

        return $report;
    }

    /** Asset rows nothing references. */
    public function orphanAssetQuery(Carbon $cutoff): Builder
    {
        return Asset::withTrashed()
            ->where('assets.created_at', '<', $cutoff)
            ->whereNotExists(fn ($q) => $q->from('canvases')->whereColumn('canvases.source_asset_id', 'assets.id'))
            ->whereNotExists(fn ($q) => $q->from('canvases')->whereColumn('canvases.thumbnail_asset_id', 'assets.id'))
            ->whereNotExists(fn ($q) => $q->from('canvas_versions')->whereColumn('canvas_versions.source_asset_id', 'assets.id'))
            ->whereNotExists(fn ($q) => $q->from('canvas_images')->whereColumn('canvas_images.source_asset_id', 'assets.id'))
            ->whereNotExists(fn ($q) => $q->from('comment_threads')->whereColumn('comment_threads.screenshot_asset_id', 'assets.id'))
            ->whereNotExists(fn ($q) => $q->from('comment_attachments')->whereColumn('comment_attachments.asset_id', 'assets.id'));
    }

    /** @param  array{orphanAssets: int, rowsOnly: int, strayFiles: int, siteFolders: int, bytes: int}  $report */
    private function pruneOrphanAssets(Carbon $cutoff, bool $dryRun, array &$report): void
    {
        $this->orphanAssetQuery($cutoff)->orderBy('assets.id')->chunkById(200, function ($assets) use ($dryRun, &$report): void {
            foreach ($assets as $asset) {
                /** @var Asset $asset */
                $sharedPath = Asset::withTrashed()
                    ->where('disk', $asset->disk)
                    ->where('path', $asset->path)
                    ->whereKeyNot($asset->id)
                    ->exists();

                if ($sharedPath) {
                    // Another row still owns this file (e.g. the current website thumbnail): drop the row only.
                    $report['rowsOnly']++;
                    if (! $dryRun) {
                        $asset->forceDelete();
                    }

                    continue;
                }

                $report['orphanAssets']++;
                $report['bytes'] += (int) $asset->size_bytes;
                if ($dryRun) {
                    continue;
                }

                $siteRoot = data_get($asset->metadata, 'site.root');
                if (is_string($siteRoot) && str_starts_with($siteRoot, 'workspaces/') && str_contains($siteRoot, '/sites/')) {
                    Storage::disk($asset->disk)->deleteDirectory($siteRoot);
                }
                Storage::disk($asset->disk)->delete($asset->path);
                $asset->forceDelete();
            }
        }, 'assets.id', 'id');
    }

    /** Files in CanvasCue's own folders that no asset row points at (left by failed or interrupted work). */
    private function pruneStrayFiles(Carbon $cutoff, bool $dryRun, array &$report): void
    {
        $disk = Storage::disk('local');
        foreach ($disk->directories('workspaces') as $workspaceDirectory) {
            foreach (self::LOCAL_FOLDERS as $folder) {
                $directory = $workspaceDirectory.'/'.$folder;
                if (! $disk->directoryExists($directory)) {
                    continue;
                }
                $files = $disk->files($directory);
                $known = $this->knownPaths('local', $files);
                foreach ($files as $file) {
                    if (isset($known[$file]) || $disk->lastModified($file) >= $cutoff->getTimestamp()) {
                        continue;
                    }
                    $report['strayFiles']++;
                    $report['bytes'] += (int) $disk->size($file);
                    if (! $dryRun) {
                        $disk->delete($file);
                    }
                }
            }
        }

        // Website thumbnails written by the renderer on the public disk.
        $public = Storage::disk('public');
        if ($public->directoryExists('thumbnails')) {
            $files = $public->allFiles('thumbnails');
            $known = $this->knownPaths('public', $files);
            foreach ($files as $file) {
                if (isset($known[$file]) || $public->lastModified($file) >= $cutoff->getTimestamp()) {
                    continue;
                }
                $report['strayFiles']++;
                $report['bytes'] += (int) $public->size($file);
                if (! $dryRun) {
                    $public->delete($file);
                }
            }
        }
    }

    /** Unpacked site folders whose asset row is gone (ADR-011). */
    private function pruneSiteFolders(Carbon $cutoff, bool $dryRun, array &$report): void
    {
        $disk = Storage::disk('local');
        $roots = [];
        Asset::withTrashed()->whereNotNull('metadata')->where('metadata', 'like', '%"root"%')
            ->select(['id', 'metadata'])->lazyById(500)
            ->each(function (Asset $asset) use (&$roots): void {
                $root = data_get($asset->metadata, 'site.root');
                if (is_string($root)) {
                    $roots[$root] = true;
                }
            });

        foreach ($disk->directories('workspaces') as $workspaceDirectory) {
            if (! $disk->directoryExists($workspaceDirectory.'/sites')) {
                continue;
            }
            foreach ($disk->directories($workspaceDirectory.'/sites') as $siteRoot) {
                if (isset($roots[$siteRoot])) {
                    continue;
                }
                $files = $disk->allFiles($siteRoot);
                $newest = collect($files)->map(fn ($file) => $disk->lastModified($file))->max() ?? 0;
                if ($newest >= $cutoff->getTimestamp()) {
                    continue;
                }
                $report['siteFolders']++;
                $report['bytes'] += collect($files)->sum(fn ($file) => $disk->size($file));
                if (! $dryRun) {
                    $disk->deleteDirectory($siteRoot);
                }
            }
        }
    }

    /**
     * @param  list<string>  $paths
     * @return array<string, true> the paths that an asset row (including soft-deleted ones) owns
     */
    private function knownPaths(string $disk, array $paths): array
    {
        $known = [];
        foreach (array_chunk($paths, 500) as $chunk) {
            foreach (DB::table('assets')->where('disk', $disk)->whereIn('path', $chunk)->pluck('path') as $path) {
                $known[$path] = true;
            }
        }

        return $known;
    }
}
