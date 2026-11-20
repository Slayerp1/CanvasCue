<?php

namespace App\Http\Controllers\Canvases;

use App\Domain\Canvases\Actions\CreateAssetCanvas;
use App\Domain\Canvases\Actions\CreateSiteCanvas;
use App\Domain\Canvases\Actions\QueueThumbnailRender;
use App\Domain\Canvases\Actions\StoreCanvasThumbnail;
use App\Domain\Canvases\Services\CanvasAssetResponse;
use App\Domain\Canvases\Services\QuotaExceeded;
use App\Domain\Canvases\Sites\StoreSiteBundle;
use App\Http\Controllers\Controller;
use App\Http\Requests\Canvases\StoreAssetCanvasRequest;
use App\Models\Canvas;
use App\Models\Project;
use App\Models\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Image and PDF canvases: upload, and authorized delivery of the reviewed file.
 */
class AssetCanvasController extends Controller
{
    public function store(StoreAssetCanvasRequest $request, Project $project, CreateAssetCanvas $createAssetCanvas): RedirectResponse
    {
        $this->create($request, $project->workspace, $createAssetCanvas, $project);

        return redirect()->to(route('projects.show', $project->public_id, false))->with('status', 'canvas-created');
    }

    public function storeGlobal(StoreAssetCanvasRequest $request, Workspace $workspace, CreateAssetCanvas $createAssetCanvas): RedirectResponse
    {
        $this->create($request, $workspace, $createAssetCanvas);

        return to_route('dashboard')->with('status', 'canvas-created');
    }

    /**
     * The canvas's file, for anyone who may open its review page (members, or anyone on a public project).
     */
    public function show(Request $request, Canvas $canvas, CanvasAssetResponse $assetResponse): StreamedResponse
    {
        $canvas->loadMissing('project');

        // Private ("Only me") canvases never use the public-project shortcut.
        if ($canvas->project?->visibility !== Project::VISIBILITY_PUBLIC || $canvas->is_private) {
            abort_unless($request->user() !== null, 401);
            Gate::forUser($request->user())->authorize('view', $canvas);
        }

        return $assetResponse->make(
            $canvas,
            $request->filled('version') ? $request->integer('version') : null,
            $request->boolean('download'),
            $request->query('image') !== null ? (string) $request->query('image') : null,
        );
    }

    /** Private dashboard thumbnail, with the same access rule as the file itself. */
    public function thumbnail(Request $request, Canvas $canvas, CanvasAssetResponse $assetResponse): StreamedResponse
    {
        $canvas->loadMissing('project');

        // Private ("Only me") canvases never use the public-project shortcut.
        if ($canvas->project?->visibility !== Project::VISIBILITY_PUBLIC || $canvas->is_private) {
            abort_unless($request->user() !== null, 401);
            Gate::forUser($request->user())->authorize('view', $canvas);
        }

        return $assetResponse->thumbnail($canvas);
    }

    /**
     * "Refresh" in canvas settings: re-capture a website's thumbnail, or let a PDF's page-1 preview
     * be regenerated the next time a manager opens it. Image canvases already show the image itself.
     */
    public function refreshThumbnail(Request $request, Canvas $canvas, QueueThumbnailRender $queueThumbnail): JsonResponse
    {
        Gate::forUser($request->user())->authorize('update', $canvas);

        if ($canvas->serverMayFetch()) {
            $queueThumbnail->handle($canvas);

            return response()->json(['status' => 'queued', 'message' => 'A new preview is being captured. It appears in a minute.']);
        }

        if ($canvas->type === Canvas::TYPE_PDF) {
            $canvas->forceFill(['thumbnail_asset_id' => null])->save();

            return response()->json(['status' => 'cleared', 'message' => 'The preview is rebuilt from page 1 the next time the PDF is opened.']);
        }

        return response()->json(['message' => 'This canvas has no preview to refresh.'], 422);
    }

    /** Page-1 thumbnail for a PDF canvas, rendered in the browser of someone who can edit the canvas. */
    public function storeThumbnail(Request $request, Canvas $canvas, StoreCanvasThumbnail $storeThumbnail): JsonResponse
    {
        Gate::forUser($request->user())->authorize('update', $canvas);
        abort_unless($canvas->type === Canvas::TYPE_PDF, 404);
        $request->validate(['thumbnail' => ['required', 'file', 'max:'.StoreCanvasThumbnail::MAX_KILOBYTES]]);

        $asset = $storeThumbnail->handle($canvas, $request->file('thumbnail'));

        return response()->json(['thumbnailUrl' => $canvas->fresh()->thumbnailUrl(), 'id' => $asset->public_id], 201);
    }

    private function create(StoreAssetCanvasRequest $request, Workspace $workspace, CreateAssetCanvas $createAssetCanvas, ?Project $project = null): void
    {
        // Static sites (.zip/.html) become uploaded-site canvases served from the proxy origin (ADR-011).
        if (StoreSiteBundle::isSiteUpload($request->file('file'))) {
            try {
                app(CreateSiteCanvas::class)->handle($workspace, $request->user(), $request->file('file'), $request->validated('title'), $project);
            } catch (QuotaExceeded) {
                throw ValidationException::withMessages(['file' => 'This workspace has reached its canvas limit.']);
            }

            return;
        }

        try {
            $canvas = $createAssetCanvas->handle(
                $workspace,
                $request->user(),
                $request->file('file'),
                $request->validated('title'),
                $project,
                array_values($request->file('more_images', [])),
            );
        } catch (QuotaExceeded) {
            throw ValidationException::withMessages(['file' => 'This workspace has reached its canvas limit.']);
        }

        // Optional page-1 thumbnail for PDFs, rendered by the uploader's browser. Best effort.
        if ($canvas->type === Canvas::TYPE_PDF && $request->file('thumbnail') !== null) {
            try {
                app(StoreCanvasThumbnail::class)->handle($canvas, $request->file('thumbnail'));
            } catch (ValidationException) {
                // A bad thumbnail never blocks the canvas; the review page can generate one later.
            }
        }

    }
}
