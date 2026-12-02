<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Canvases\Actions\BuildReviewSurfaceState;
use App\Domain\Canvases\Actions\CreateExtensionCanvas;
use App\Domain\Canvases\Enums\ReviewAudience;
use App\Domain\Canvases\Services\QuotaExceeded;
use App\Domain\Comments\Actions\CreateCommentReply;
use App\Domain\Comments\Actions\CreateCommentThread;
use App\Domain\Comments\Actions\UpdateCommentThreadStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Comments\StoreCommentReplyRequest;
use App\Http\Requests\Comments\UpdateCommentThreadStatusRequest;
use App\Http\Requests\Extension\StoreExtensionThreadRequest;
use App\Models\Canvas;
use App\Models\Comment;
use App\Models\CommentThread;
use App\Models\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * API for the CanvasCue browser extension: find the canvases for the page the reviewer is on,
 * read their threads, and pin new comments. Every request is authorized per canvas.
 */
class ExtensionController extends Controller
{
    public function session(Request $request): JsonResponse
    {
        $workspaces = Workspace::query()
            ->whereIn('id', $request->user()->workspaceMemberships()->pluck('workspace_id'))
            ->orderBy('name')
            ->get(['id', 'public_id', 'name'])
            ->filter(fn (Workspace $workspace): bool => Gate::forUser($request->user())->allows('createGlobal', [Canvas::class, $workspace]))
            ->map(fn (Workspace $workspace): array => ['id' => $workspace->public_id, 'name' => $workspace->name])
            ->values();

        return response()->json([
            'user' => ['name' => $request->user()->name],
            'workspaces' => $workspaces,
        ]);
    }

    /**
     * Create a canvas for the site the reviewer is on. Unreachable/private sites become extension-only.
     */
    public function storeCanvas(Request $request, CreateExtensionCanvas $createExtensionCanvas): JsonResponse
    {
        $validated = $request->validate([
            'url' => ['required', 'string', 'max:2048'],
            'workspace' => ['required', 'string'],
            'title' => ['nullable', 'string', 'max:160'],
        ]);
        $workspace = Workspace::query()->where('public_id', $validated['workspace'])->firstOrFail();
        Gate::forUser($request->user())->authorize('createGlobal', [Canvas::class, $workspace]);

        try {
            $canvas = $createExtensionCanvas->handle($workspace, $request->user(), $validated['url'], $validated['title'] ?? null);
        } catch (QuotaExceeded) {
            throw ValidationException::withMessages(['url' => 'This workspace has reached its canvas limit.']);
        }

        return response()->json(['canvas' => $this->canvasPayload($canvas->fresh(['project', 'workspace']), $request)], 201);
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
            'canvases' => $canvases->map(fn (Canvas $canvas): array => $this->canvasPayload($canvas, $request))->all(),
        ]);
    }

    /** @return array<string, mixed> */
    private function canvasPayload(Canvas $canvas, Request $request): array
    {
        return [
            'id' => $canvas->public_id,
            'title' => $canvas->title,
            'url' => $canvas->normalized_url,
            'workspace' => $canvas->workspace?->name,
            'project' => $canvas->project?->name,
            'extensionOnly' => $canvas->isExtensionOnly(),
            'reviewUrl' => route('canvases.review', $canvas->public_id),
            'canComment' => Gate::forUser($request->user())->allows('create', [CommentThread::class, $canvas]),
        ];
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
            body: (string) ($request->validated('body') ?? ''),
            suggestion: $request->validated('suggestion'),
            title: $request->validated('title'),
            version: $canvas->versions()->orderByDesc('version_number')->first(),
            visibility: $request->validated('visibility') ?? CommentThread::VISIBILITY_PUBLIC,
        );

        return response()->json([
            'thread' => $buildReviewSurfaceState->threadPayload($thread->fresh(), $request->user()),
        ], 201);
    }

    /** Reply from the overlay. Same rules and authorization as the review page ("reply" policy). */
    public function storeReply(
        StoreCommentReplyRequest $request,
        CommentThread $commentThread,
        CreateCommentReply $createCommentReply,
        BuildReviewSurfaceState $buildReviewSurfaceState,
    ): JsonResponse {
        $createCommentReply->handle(
            thread: $commentThread,
            author: $request->user(),
            body: $request->validated('body'),
            visibility: $request->validated('visibility') ?? Comment::VISIBILITY_PUBLIC,
        );

        return response()->json(['thread' => $this->freshThread($commentThread, $request, $buildReviewSurfaceState)], 201);
    }

    /** Status change from the overlay. Same rules and authorization as the review page. */
    public function updateStatus(
        UpdateCommentThreadStatusRequest $request,
        CommentThread $commentThread,
        UpdateCommentThreadStatus $updateCommentThreadStatus,
        BuildReviewSurfaceState $buildReviewSurfaceState,
    ): JsonResponse {
        try {
            $updateCommentThreadStatus->handle(thread: $commentThread, actor: $request->user(), status: $request->validated('status'));
        } catch (\InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['status' => $exception->getMessage()]);
        }

        return response()->json(['thread' => $this->freshThread($commentThread, $request, $buildReviewSurfaceState)]);
    }

    /** @return array<string, mixed> */
    private function freshThread(CommentThread $thread, Request $request, BuildReviewSurfaceState $buildReviewSurfaceState): array
    {
        $thread = $thread->fresh([
            'creator:id,name',
            'guestIdentity:id,display_name',
            'assignee:id,public_id,name',
            'comments' => fn ($query) => $query->oldest()->with(['author:id,name', 'guestIdentity:id,display_name', 'mentions.mentionedUser:id,public_id', 'reactions', 'attachments.asset']),
        ]);

        return $buildReviewSurfaceState->threadPayload($thread, $request->user());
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
