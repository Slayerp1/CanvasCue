<?php

namespace App\Http\Controllers\Canvases;

use App\Domain\Activity\Actions\RecordActivity;
use App\Domain\Canvases\Actions\CreateCanvasVersion;
use App\Domain\Canvases\Actions\StoreCanvasSourceFile;
use App\Domain\Canvases\Sites\StoreSiteBundle;
use App\Http\Controllers\Controller;
use App\Models\Canvas;
use App\Models\CanvasVersion;
use App\Models\CommentThread;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class CanvasVersionController extends Controller
{
    public function store(
        Request $request,
        Canvas $canvas,
        CreateCanvasVersion $createCanvasVersion,
        StoreCanvasSourceFile $storeSourceFile,
    ): RedirectResponse {
        Gate::forUser($request->user())->authorize('update', $canvas);

        $validated = $request->validate(['name' => ['nullable', 'string', 'max:120']]);

        // Image/PDF canvases may upload a replacement file of the same kind for the new round.
        $asset = null;
        $siteBundle = app(StoreSiteBundle::class);
        if ($canvas->type === Canvas::TYPE_SITE && $request->hasFile('file')) {
            $request->validate(['file' => ['file', 'max:'.Canvas::ASSET_MAX_KILOBYTES]], ['file.max' => 'Files can be up to 25 MB.']);
            $asset = $siteBundle->handle($canvas->workspace_id, $request->user(), $request->file('file'));
        } elseif ($canvas->isAssetCanvas() && $request->hasFile('file')) {
            $request->validate(['file' => ['file', 'max:'.Canvas::ASSET_MAX_KILOBYTES]], ['file.max' => 'Files can be up to 25 MB.']);
            $asset = $storeSourceFile->handle($canvas->workspace_id, $request->user(), $request->file('file'), $canvas->type)['asset'];
        }

        try {
            $createCanvasVersion->execute($canvas, $request->user(), sourceAsset: $asset, name: $validated['name'] ?? null);
        } catch (\Throwable $exception) {
            if ($asset !== null) {
                $canvas->type === Canvas::TYPE_SITE ? $siteBundle->discard($asset) : $storeSourceFile->discard($asset);
            }

            throw $exception;
        }

        return back()->with('status', 'canvas-version-created');
    }

    public function update(Request $request, Canvas $canvas, CanvasVersion $version): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('update', $canvas);
        abort_unless($version->canvas_id === $canvas->id, 404);
        $validated = $request->validate(['name' => ['nullable', 'string', 'max:120']]);

        $name = trim((string) ($validated['name'] ?? ''));
        $previous = $version->name;
        $version->update(['name' => $name === '' ? null : mb_substr($name, 0, 120)]);
        $recordActivity = app(RecordActivity::class);
        $recordActivity->handle($canvas->workspace_id, $request->user(), $version, 'canvas.version_renamed', [
            'canvas_public_id' => $canvas->public_id,
            'version_public_id' => $version->public_id,
            'version_number' => $version->version_number,
            'had_name' => $previous !== null,
        ]);

        return back()->with('status', 'canvas-version-renamed');
    }

    /**
     * Permanently delete an older version with its comments and decisions. The latest version (the open
     * review round) can never be deleted, so a canvas always keeps at least one version.
     */
    public function destroy(Request $request, Canvas $canvas, CanvasVersion $version): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('update', $canvas);
        abort_unless($version->canvas_id === $canvas->id, 404);

        $latestId = $canvas->versions()->orderByDesc('version_number')->value('id');
        if ($version->id === $latestId) {
            throw ValidationException::withMessages(['version' => 'The latest version cannot be deleted.']);
        }

        DB::transaction(function () use ($request, $canvas, $version): void {
            $threadCount = CommentThread::query()->withoutGlobalScopes()->where('canvas_version_id', $version->id)->count();
            app(RecordActivity::class)->handle($canvas->workspace_id, $request->user(), $canvas, 'canvas.version_deleted', [
                'canvas_public_id' => $canvas->public_id,
                'version_number' => $version->version_number,
                'deleted_threads' => $threadCount,
            ]);
            // Threads, their comments and the version's decisions cascade with the version.
            $version->delete();
        });

        return redirect()->to(route('canvases.review', $canvas->public_id, false))->with('status', 'canvas-version-deleted');
    }
}
