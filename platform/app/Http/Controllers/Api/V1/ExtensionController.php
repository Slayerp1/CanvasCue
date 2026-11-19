<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Canvases\Actions\BuildReviewSurfaceState;
use App\Domain\Canvases\Enums\ReviewAudience;
use App\Domain\Comments\Actions\CreateCommentThread;
use App\Http\Controllers\Controller;
use App\Http\Requests\Extension\StoreExtensionThreadRequest;
use App\Models\Canvas;
use App\Models\CommentThread;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * API for the CanvasCue browser extension: find the canvases for the page the reviewer is on,
 * read their threads, and pin new comments. Every request is authorized per canvas.
 */
class ExtensionController extends Controller
{
    public function session(Request $request): JsonResponse
    {
        return response()->json([
            'user' => ['name' => $request->user()->name],
        ]);
    }

    /**
     * Website canvases the reviewer can view whose site matches the given page URL (scheme, host and port).
     */
    public function canvases(Request $request): JsonResponse
    {
        $validated = $request->validate(['url' => ['required', 'string', 'max:2048']]);
        $origin = $this->origin($validated['url']);
        if ($origin === null) {
            return response()->json(['canvases' => []]);
        }

        $user = $request->user();
        $workspaceIds = $user->workspaceMemberships()->pluck('workspace_id');

        $canvases = Canvas::query()
            ->whereIn('workspace_id', $workspaceIds)
            ->where('type', Canvas::TYPE_WEBSITE)
            ->whereNull('archived_at')
            ->where(fn ($query) => $query
                ->where('normalized_url', $origin)
                ->orWhere('normalized_url', 'like', addcslashes($origin, '%_\\').'/%'))
            ->with(['project:id,public_id,workspace_id,name,visibility', 'workspace:id,public_id,name'])
            ->latest('updated_at')
            ->limit(50)
            ->get()
            ->filter(fn (Canvas $canvas): bool => Gate::forUser($user)->allows('view', $canvas))
            ->values();

        return response()->json([
            'canvases' => $canvases->map(fn (Canvas $canvas): array => [
                'id' => $canvas->public_id,
                'title' => $canvas->title,
                'url' => $canvas->normalized_url,
                'workspace' => $canvas->workspace?->name,
                'project' => $canvas->project?->name,
                'reviewUrl' => route('canvases.review', $canvas->public_id),
                'canComment' => Gate::forUser($user)->allows('create', [CommentThread::class, $canvas]),
            ])->all(),
        ]);
    }

    public function threads(Request $request, Canvas $canvas, BuildReviewSurfaceState $buildReviewSurfaceState): JsonResponse
    {
        Gate::forUser($request->user())->authorize('view', $canvas);
        abort_unless($canvas->type === Canvas::TYPE_WEBSITE, 404);

        $review = $buildReviewSurfaceState->handle(
            canvas: $canvas,
            latestRenderJob: null,
            viewer: $request->user(),
            version: $canvas->versions()->orderByDesc('version_number')->first(),
            audience: ReviewAudience::Team,
        );

        return response()->json(['threads' => $review['threads']]);
    }

    public function storeThread(
        StoreExtensionThreadRequest $request,
        Canvas $canvas,
        CreateCommentThread $createCommentThread,
        BuildReviewSurfaceState $buildReviewSurfaceState,
    ): JsonResponse {
        abort_unless($canvas->type === Canvas::TYPE_WEBSITE, 404);

        $thread = $createCommentThread->handle(
            canvas: $canvas,
            author: $request->user(),
            anchor: $request->validated('anchor'),
            body: $request->validated('body'),
            title: $request->validated('title'),
            version: $canvas->versions()->orderByDesc('version_number')->first(),
            visibility: $request->validated('visibility') ?? CommentThread::VISIBILITY_PUBLIC,
        );

        return response()->json([
            'thread' => $buildReviewSurfaceState->threadPayload($thread->fresh(), $request->user()),
        ], 201);
    }

    private function origin(string $url): ?string
    {
        $parts = parse_url(trim($url));
        if (! is_array($parts) || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true) || empty($parts['host'])) {
            return null;
        }

        return strtolower($parts['scheme']).'://'.strtolower($parts['host']).(isset($parts['port']) ? ':'.$parts['port'] : '');
    }
}
