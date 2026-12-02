<?php

namespace App\Http\Controllers\Canvases;

use App\Domain\Canvases\Actions\ManageCanvasImages;
use App\Http\Controllers\Controller;
use App\Models\Canvas;
use App\Models\CanvasImage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Images of a multi-image canvas (ADR-009): add, replace, rename, reorder, delete. People who can
 * edit the canvas may change the latest version's images; everyone who can view it sees them.
 */
class CanvasImageController extends Controller
{
    public function store(Request $request, Canvas $canvas, ManageCanvasImages $images): JsonResponse
    {
        Gate::forUser($request->user())->authorize('update', $canvas);
        $request->validate([
            'files' => ['required', 'array', 'min:1', 'max:'.CanvasImage::MAX_PER_UPLOAD],
            'files.*' => ['file', 'max:'.Canvas::ASSET_MAX_KILOBYTES, 'mimetypes:image/png,image/jpeg,image/gif,image/webp'],
        ], [
            'files.*.mimetypes' => 'Add PNG, JPEG, GIF or WebP images only.',
            'files.*.max' => 'Images can be up to 25 MB each.',
            'files.max' => 'Upload up to '.CanvasImage::MAX_PER_UPLOAD.' images at a time.',
        ]);

        $created = $images->add($canvas, $request->user(), array_values($request->file('files')));

        return response()->json(['images' => array_map(fn (CanvasImage $image) => $image->public_id, $created)], 201);
    }

    public function replace(Request $request, Canvas $canvas, CanvasImage $image, ManageCanvasImages $images): JsonResponse
    {
        Gate::forUser($request->user())->authorize('update', $canvas);
        $request->validate([
            'file' => ['required', 'file', 'max:'.Canvas::ASSET_MAX_KILOBYTES, 'mimetypes:image/png,image/jpeg,image/gif,image/webp'],
        ], ['file.mimetypes' => 'Replace it with a PNG, JPEG, GIF or WebP image.', 'file.max' => 'Images can be up to 25 MB.']);

        $images->replace($canvas, $image, $request->user(), $request->file('file'));

        return response()->json(['replaced' => $image->public_id]);
    }

    public function update(Request $request, Canvas $canvas, CanvasImage $image, ManageCanvasImages $images): JsonResponse
    {
        Gate::forUser($request->user())->authorize('update', $canvas);
        $validated = $request->validate(['name' => ['required', 'string', 'max:200']]);

        $images->rename($canvas, $image, $validated['name']);

        return response()->json(['renamed' => $image->public_id]);
    }

    public function reorder(Request $request, Canvas $canvas, ManageCanvasImages $images): JsonResponse
    {
        Gate::forUser($request->user())->authorize('update', $canvas);
        $validated = $request->validate([
            'order' => ['required', 'array', 'max:'.CanvasImage::MAX_PER_CANVAS],
            'order.*' => ['required', 'string', 'max:26'],
        ]);

        $images->reorder($canvas, $request->user(), array_values($validated['order']));

        return response()->json(['reordered' => true]);
    }

    public function destroy(Request $request, Canvas $canvas, CanvasImage $image, ManageCanvasImages $images): JsonResponse
    {
        Gate::forUser($request->user())->authorize('update', $canvas);

        $images->delete($canvas, $image, $request->user());

        return response()->json(['deleted' => $image->public_id]);
    }
}
