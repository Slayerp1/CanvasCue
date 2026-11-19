<?php

namespace App\Http\Controllers\Canvases;

use App\Domain\Canvases\Actions\CreateCanvasVersion;
use App\Domain\Canvases\Actions\StoreCanvasSourceFile;
use App\Http\Controllers\Controller;
use App\Models\Canvas;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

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
        if ($canvas->isAssetCanvas() && $request->hasFile('file')) {
            $request->validate(['file' => ['file', 'max:'.Canvas::ASSET_MAX_KILOBYTES]], ['file.max' => 'Files can be up to 25 MB.']);
            $asset = $storeSourceFile->handle($canvas->workspace_id, $request->user(), $request->file('file'), $canvas->type)['asset'];
        }

        try {
            $createCanvasVersion->execute($canvas, $request->user(), sourceAsset: $asset, name: $validated['name'] ?? null);
        } catch (\Throwable $exception) {
            if ($asset !== null) {
                $storeSourceFile->discard($asset);
            }

            throw $exception;
        }

        return back()->with('status', 'canvas-version-created');
    }
}
