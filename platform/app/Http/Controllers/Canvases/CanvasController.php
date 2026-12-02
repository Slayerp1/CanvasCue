<?php

namespace App\Http\Controllers\Canvases;

use App\Domain\Canvases\Actions\ArchiveCanvas;
use App\Domain\Canvases\Actions\BuildNextSteps;
use App\Domain\Canvases\Actions\BuildReviewSurfaceState;
use App\Domain\Canvases\Actions\CreateWebsiteCanvas;
use App\Domain\Canvases\Actions\DeleteCanvas;
use App\Domain\Canvases\Actions\FinishCanvasReview;
use App\Domain\Canvases\Actions\MoveCanvas;
use App\Domain\Canvases\Actions\RecordCanvasView;
use App\Domain\Canvases\Actions\ReopenCanvasReview;
use App\Domain\Canvases\Actions\RestoreCanvas;
use App\Domain\Canvases\Actions\StoreDirectIframeCompatibility;
use App\Domain\Canvases\Actions\StoreLocalFixtureIframeCompatibility;
use App\Domain\Canvases\Enums\ReviewAudience;
use App\Domain\Canvases\Enums\ReviewDecisionOutcome;
use App\Domain\Canvases\Services\CanvasAssetResponse;
use App\Domain\Canvases\Services\ProxyPreviewRenderer;
use App\Domain\Canvases\Services\QuotaExceeded;
use App\Domain\Canvases\Services\UnsafeWebsiteUrlException;
use App\Domain\Canvases\Services\WebsiteUrlSafety;
use App\Domain\Comments\Actions\BuildThreadActivity;
use App\Domain\Comments\Actions\BulkUpdateCommentThreads;
use App\Domain\Comments\Actions\CreateCommentReply;
use App\Domain\Comments\Actions\CreateCommentThread;
use App\Domain\Comments\Actions\DeleteComment;
use App\Domain\Comments\Actions\MarkCommentThreadsRead;
use App\Domain\Comments\Actions\ToggleCommentReaction;
use App\Domain\Comments\Actions\UpdateComment;
use App\Domain\Comments\Actions\UpdateCommentThreadStatus;
use App\Domain\Comments\Actions\UpdateCommentThreadTriage;
use App\Domain\Comments\Actions\UpdateCommentThreadVisibility;
use App\Domain\Comments\Services\AttachmentResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\Canvases\StoreCanvasRequest;
use App\Http\Requests\Canvases\StoreReviewDecisionRequest;
use App\Http\Requests\Comments\StoreCommentReplyRequest;
use App\Http\Requests\Comments\StoreCommentThreadRequest;
use App\Http\Requests\Comments\UpdateCommentRequest;
use App\Http\Requests\Comments\UpdateCommentThreadStatusRequest;
use App\Http\Requests\Comments\UpdateCommentThreadTriageRequest;
use App\Models\Canvas;
use App\Models\CanvasView;
use App\Models\Comment;
use App\Models\CommentAttachment;
use App\Models\CommentReaction;
use App\Models\CommentThread;
use App\Models\CommentThreadRead;
use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CanvasController extends Controller
{
    public function show(Request $request, Canvas $canvas): Response|RedirectResponse
    {
        $canvas->load('project:id,public_id,workspace_id,name,visibility');

        // Private ("Only me") canvases never use the public-project shortcut.
        if ($canvas->project?->visibility !== Project::VISIBILITY_PUBLIC || $canvas->is_private) {
            if (! auth()->check()) {
                return redirect()->route('login');
            }
            Gate::forUser($request->user())->authorize('view', $canvas);
        }

        $canvas->load([
            'project:id,public_id,workspace_id,name',
            'workspace:id,public_id,name',
            'renderJobs' => fn ($query) => $query
                ->latest()
                ->limit(10)
                ->select(['id', 'public_id', 'canvas_id', 'type', 'status', 'target_url', 'error_code', 'safe_message', 'created_at', 'started_at', 'finished_at']),
        ]);

        return Inertia::render('canvases/show', [
            'canvas' => [
                'id' => $canvas->public_id,
                'title' => $canvas->title,
                'type' => $canvas->type,
                'status' => $canvas->status,
                'sourceUrl' => $canvas->source_url,
                'normalizedUrl' => $canvas->normalized_url,
                'archivedAt' => $canvas->archived_at?->toISOString(),
                'createdAt' => $canvas->created_at?->toISOString(),
                'project' => $canvas->project ? [
                    'id' => $canvas->project->public_id,
                    'name' => $canvas->project->name,
                ] : null,
                'workspace' => [
                    'id' => $canvas->workspace->public_id,
                    'name' => $canvas->workspace->name,
                ],
                'renderJobs' => $canvas->renderJobs->map(fn ($renderJob): array => [
                    'id' => $renderJob->public_id,
                    'type' => $renderJob->type,
                    'status' => $renderJob->status,
                    'targetUrl' => $renderJob->target_url,
                    'errorCode' => $renderJob->error_code,
                    'safeMessage' => $renderJob->safe_message,
                    'createdAt' => $renderJob->created_at?->toISOString(),
                    'startedAt' => $renderJob->started_at?->toISOString(),
                    'finishedAt' => $renderJob->finished_at?->toISOString(),
                ])->all(),
            ],
        ]);
    }

    public function review(Request $request, Canvas $canvas, BuildReviewSurfaceState $buildReviewSurfaceState): Response|RedirectResponse
    {
        $canvas->load('project:id,public_id,workspace_id,name,visibility');

        // Private ("Only me") canvases never use the public-project shortcut.
        if ($canvas->project?->visibility !== Project::VISIBILITY_PUBLIC || $canvas->is_private) {
            if (! auth()->check()) {
                return redirect()->route('login');
            }
            Gate::forUser($request->user())->authorize('view', $canvas);
        }

        $canvas->load([
            'project:id,public_id,workspace_id,name',
            'workspace:id,public_id,name',
            'versions' => fn ($query) => $query->orderBy('version_number', 'desc'),
            'renderJobs' => fn ($query) => $query
                ->latest()
                ->limit(1)
                ->select(['id', 'public_id', 'canvas_id', 'type', 'status', 'target_url', 'error_code', 'safe_message', 'result', 'created_at', 'started_at', 'finished_at']),
        ]);

        $latestRenderJob = $canvas->renderJobs->first();

        $storedIframe = data_get($canvas->settings, 'review_surface.iframe');
        if (! is_array($storedIframe) && $canvas->serverMayFetch() && ! app()->runningUnitTests()) {
            try {
                $appOrigin = $request->getSchemeAndHttpHost();
                $isLocalFixture = str_contains($canvas->normalized_url, '127.0.0.1:8787') || str_contains($canvas->normalized_url, 'localhost:8787') || str_contains($canvas->normalized_url, '127.0.0.1:8788') || str_contains($canvas->normalized_url, 'localhost:8788');

                $storeDirectIframeCompatibility = app(StoreDirectIframeCompatibility::class);
                $canvas = $storeDirectIframeCompatibility->handle($canvas, $appOrigin, $isLocalFixture, $request->user());
            } catch (\Exception $e) {
                // Silently fallback so target page unavailability doesn't break review rendering
            }
        }

        // Get requested version or default to the latest active version
        $versionNumber = $request->query('version');
        $currentVersion = $versionNumber
            ? $canvas->versions->where('version_number', $versionNumber)->first()
            : $canvas->versions->first();

        $versionThreadCounts = CommentThread::query()->where('canvas_id', $canvas->id)
            ->selectRaw('canvas_version_id, count(*) as total')->groupBy('canvas_version_id')
            ->pluck('total', 'canvas_version_id');

        if (! $currentVersion) {
            abort(404, 'Version not found.');
        }

        $viewer = $this->authorizedReviewViewer($request, $canvas);
        $isGuest = $viewer === null;

        // "Previously viewed" in the Share dialog. Best effort: never blocks the page.
        rescue(fn () => app(RecordCanvasView::class)->handle($canvas, $viewer), report: true);

        $review = $buildReviewSurfaceState->handle(
            canvas: $canvas,
            latestRenderJob: $latestRenderJob,
            threadFilter: (string) $request->query('thread_filter', 'all'),
            highlightedThreadId: $request->query('thread') !== null ? (string) $request->query('thread') : null,
            threadSort: (string) $request->query('thread_sort', 'latest'),
            viewer: $viewer,
            version: $currentVersion,
            audience: $isGuest ? ReviewAudience::Guest : ReviewAudience::Team,
        );

        $review['capabilities'] = [
            'refreshFixtureIframe' => $viewer ? $this->canRefreshFixtureIframeCompatibility($request, $canvas) : false,
            'refreshPublicIframe' => $viewer ? Gate::forUser($viewer)->allows('update', $canvas) : false,
            'manage' => $viewer ? Gate::forUser($viewer)->allows('update', $canvas) : false,
        ];

        if ($isGuest) {
            // Public-project visitors without a guest link (anonymous, or signed in but not a member) have
            // no guest identity, and every write and file endpoint is members- or guest-token-only. They get
            // a view-only page: no comment, reply, reaction or finish controls, and no screenshot or
            // attachment links that would only fail for them.
            $review['guest'] = [
                'name' => null,
                'needsName' => false,
                'canComment' => false,
                'viewOnly' => true,
            ];
            $review['threads'] = array_map(fn (array $thread): array => [
                ...$thread,
                'hasScreenshot' => false,
                'screenshotVersion' => null,
                'comments' => array_map(fn (array $comment): array => [...$comment, 'attachments' => []], $thread['comments']),
            ], $review['threads']);
        }

        return Inertia::render('canvases/review', [
            'canvas' => [
                'id' => $canvas->public_id,
                'title' => $canvas->title,
                'type' => $canvas->type,
                'extensionOnly' => $canvas->isExtensionOnly(),
                // Share dialog state.
                'guestAccessMode' => $canvas->guest_access_mode,
                'isPrivate' => (bool) $canvas->is_private,
                'guestCommentingEnabled' => $canvas->guest_commenting_enabled,
                'feedbackDeadlineAt' => $canvas->feedback_deadline_at?->toISOString(),
                'asset' => app(CanvasAssetResponse::class)->payload($canvas, route('canvases.asset', $canvas->public_id, false), $currentVersion),
                'status' => $canvas->status,
                'sourceUrl' => $canvas->source_url,
                'normalizedUrl' => $canvas->normalized_url,
                'project' => $canvas->project ? [
                    'id' => $canvas->project->public_id,
                    'name' => $canvas->project->name,
                ] : null,
                'workspace' => [
                    'id' => $canvas->workspace->public_id,
                    'name' => $canvas->workspace->name,
                ],
                'versions' => $canvas->versions->map(fn ($v) => [
                    'id' => $v->public_id,
                    'versionNumber' => $v->version_number,
                    'name' => $v->name,
                    'status' => $v->status,
                    'createdAt' => $v->created_at?->toISOString(),
                    'threadCount' => (int) ($versionThreadCounts[$v->id] ?? 0),
                ])->values()->all(),
                'currentVersion' => [
                    'id' => $currentVersion->public_id,
                    'versionNumber' => $currentVersion->version_number,
                    'name' => $currentVersion->name,
                    // Older versions take replies but no new threads.
                    'isLatest' => $currentVersion->id === $canvas->versions->first()?->id,
                ],
                'review' => $review,
            ],
            'isGuest' => $isGuest,
            'guestToken' => null,
        ]);
    }

    public function compare(
        Request $request,
        Canvas $canvas,
        BuildReviewSurfaceState $buildReviewSurfaceState,
    ): Response|RedirectResponse {
        $canvas->load('project:id,public_id,workspace_id,name,visibility');

        // Private ("Only me") canvases never use the public-project shortcut.
        if ($canvas->project?->visibility !== Project::VISIBILITY_PUBLIC || $canvas->is_private) {
            if (! auth()->check()) {
                return redirect()->route('login');
            }
            Gate::authorize('view', $canvas);
        }

        $canvas->loadMissing([
            'project',
            'workspace',
            'versions' => function ($query) {
                $query->orderBy('version_number', 'desc');
            },
        ]);

        $baseVersionId = $request->query('base_version_id');
        $compareVersionId = $request->query('compare_version_id');

        $baseVersion = $baseVersionId
            ? $canvas->versions->firstWhere('public_id', $baseVersionId)
            : $canvas->versions->first();

        $compareVersion = $compareVersionId
            ? $canvas->versions->firstWhere('public_id', $compareVersionId)
            : $canvas->versions->get(1) ?? $canvas->versions->first();

        $latestRenderJobBase = $canvas->renderJobs()
            ->where('canvas_version_id', $baseVersion?->id)
            ->latest()
            ->first() ?? $canvas->renderJobs()->latest()->first();

        $latestRenderJobCompare = $canvas->renderJobs()
            ->where('canvas_version_id', $compareVersion?->id)
            ->latest()
            ->first() ?? $canvas->renderJobs()->latest()->first();

        $viewer = $this->authorizedReviewViewer($request, $canvas);
        $audience = $viewer === null ? ReviewAudience::Guest : ReviewAudience::Team;

        $baseReview = $buildReviewSurfaceState->handle(
            canvas: $canvas,
            latestRenderJob: $latestRenderJobBase,
            threadFilter: 'all',
            highlightedThreadId: null,
            threadSort: 'latest',
            viewer: $viewer,
            version: $baseVersion,
            audience: $audience,
        );

        $compareReview = $buildReviewSurfaceState->handle(
            canvas: $canvas,
            latestRenderJob: $latestRenderJobCompare,
            threadFilter: 'all',
            highlightedThreadId: null,
            threadSort: 'latest',
            viewer: $viewer,
            version: $compareVersion,
            audience: $audience,
        );

        $baseReview['capabilities'] = [
            'refreshFixtureIframe' => false,
            'refreshPublicIframe' => false,
        ];

        $compareReview['capabilities'] = [
            'refreshFixtureIframe' => false,
            'refreshPublicIframe' => false,
        ];

        return Inertia::render('canvases/compare', [
            'canvas' => [
                'id' => $canvas->public_id,
                'title' => $canvas->title,
                'status' => $canvas->status,
                'sourceUrl' => $canvas->source_url,
                'normalizedUrl' => $canvas->normalized_url,
                'project' => $canvas->project ? [
                    'id' => $canvas->project->public_id,
                    'name' => $canvas->project->name,
                ] : null,
                'workspace' => [
                    'id' => $canvas->workspace->public_id,
                    'name' => $canvas->workspace->name,
                ],
                'versions' => $canvas->versions->map(fn ($v) => [
                    'id' => $v->public_id,
                    'versionNumber' => $v->version_number,
                    'name' => $v->name,
                    'status' => $v->status,
                    'createdAt' => $v->created_at?->toISOString(),
                ])->values()->all(),
            ],
            'baseVersion' => [
                'id' => $baseVersion?->public_id,
                'versionNumber' => $baseVersion?->version_number,
                'review' => $baseReview,
                'asset' => $baseVersion ? app(CanvasAssetResponse::class)->payload($canvas, route('canvases.asset', $canvas->public_id, false), $baseVersion) : null,
            ],
            'compareVersion' => [
                'id' => $compareVersion?->public_id,
                'versionNumber' => $compareVersion?->version_number,
                'review' => $compareReview,
                'asset' => $compareVersion ? app(CanvasAssetResponse::class)->payload($canvas, route('canvases.asset', $canvas->public_id, false), $compareVersion) : null,
            ],
        ]);
    }

    public function refreshFixtureIframeCompatibility(
        Request $request,
        Canvas $canvas,
        StoreLocalFixtureIframeCompatibility $storeLocalFixtureIframeCompatibility,
    ): RedirectResponse {
        abort_unless($this->isLocalFixtureRefreshEnvironment(), 404);

        Gate::forUser($request->user())->authorize('update', $canvas);
        abort_unless($canvas->serverMayFetch(), 404);

        try {
            $storeLocalFixtureIframeCompatibility->handle($canvas, $request->getSchemeAndHttpHost());
        } catch (UnsafeWebsiteUrlException) {
            throw ValidationException::withMessages([
                'target_url' => 'Only local review fixture URLs can be refreshed from this developer action.',
            ]);
        }

        return back()->with('status', 'fixture-iframe-refreshed');
    }

    public function refreshPublicIframeCompatibility(
        Request $request,
        Canvas $canvas,
        StoreDirectIframeCompatibility $storeDirectIframeCompatibility,
    ): RedirectResponse {
        Gate::forUser($request->user())->authorize('update', $canvas);
        abort_unless($canvas->serverMayFetch(), 404);

        try {
            $storeDirectIframeCompatibility->handle($canvas, $request->getSchemeAndHttpHost(), actor: $request->user());
        } catch (UnsafeWebsiteUrlException) {
            throw ValidationException::withMessages([
                'target_url' => 'This target URL cannot be safely checked for iframe preview.',
            ]);
        }

        return back()->with('status', 'public-iframe-refreshed');
    }

    public function proxyPreview(Request $request, Canvas $canvas, ProxyPreviewRenderer $proxyPreviewRenderer): \Illuminate\Http\Response
    {
        Gate::forUser($request->user())->authorize('view', $canvas);
        abort_unless($canvas->serverMayFetch(), 404);

        try {
            $result = $proxyPreviewRenderer->render($canvas);
        } catch (UnsafeWebsiteUrlException|RuntimeException $exception) {
            $safeMessage = $exception instanceof UnsafeWebsiteUrlException
                ? 'CanvasCue blocked this target during safe proxy validation.'
                : $exception->getMessage();

            return response($this->proxyErrorHtml($safeMessage), 422)
                ->header('Content-Type', 'text/html; charset=UTF-8')
                ->header('Cache-Control', 'no-store')
                ->header('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline';");
        }

        return response($result->html)
            ->header('Content-Type', 'text/html; charset=UTF-8')
            ->header('Cache-Control', 'no-store')
            ->header('X-CanvasCue-Proxied-Url', $result->finalUrl)
            // The page is the target site's own HTML on the app origin. The CSP sandbox (same flags as the
            // review iframe, no allow-same-origin) gives it an opaque origin even when opened directly in a
            // tab, so its scripts can never act with the viewer's CanvasCue session.
            ->header('Content-Security-Policy', "default-src * data: blob: 'unsafe-inline' 'unsafe-eval'; frame-ancestors 'self'; sandbox allow-scripts allow-forms allow-popups;");
    }

    private function proxyErrorHtml(string $safeMessage): string
    {
        $message = e($safeMessage);

        return <<<HTML
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Proxy preview unavailable</title>
  <style>
    body { font-family: system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif; margin: 0; min-height: 100vh; display: grid; place-items: center; color: #242424; background: #fff; }
    main { max-width: 520px; text-align: center; padding: 32px; }
    h1 { font-size: 24px; margin: 0 0 12px; }
    p { color: #777; line-height: 1.5; margin: 0; }
  </style>
</head>
<body>
  <main>
    <h1>Proxy preview unavailable</h1>
    <p>{$message}</p>
  </main>
</body>
</html>
HTML;
    }

    public function storeCommentThread(
        StoreCommentThreadRequest $request,
        Canvas $canvas,
        CreateCommentThread $createCommentThread,
        BuildReviewSurfaceState $buildReviewSurfaceState,
    ): RedirectResponse|JsonResponse {
        $versionId = $request->input('canvas_version_id');
        $version = $versionId
            ? $canvas->versions()->where('public_id', $versionId)->first()
            : $canvas->versions()->orderByDesc('version_number')->first();

        $thread = $createCommentThread->handle(
            canvas: $canvas,
            author: $request->user(),
            anchor: $request->validated('anchor'),
            body: (string) ($request->validated('body') ?? ''),
            suggestion: $request->validated('suggestion'),
            title: $request->validated('title'),
            version: $version,
            visibility: $request->validated('visibility') ?? CommentThread::VISIBILITY_PUBLIC,
            attachments: array_values($request->file('attachments', [])),
        );

        // The review page posts with fetch and swaps its optimistic pin for this payload, so a new
        // comment costs one request instead of a redirect plus a full review-page rebuild.
        if ($request->wantsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'thread' => $buildReviewSurfaceState->threadPayload(
                    $this->loadThreadForPayload($thread),
                    $request->user(),
                    ReviewAudience::Team,
                    unread: false,
                ),
            ], 201)->header('Cache-Control', 'no-store');
        }

        // The review page opens the new comment in the sidebar, like Pastel.
        return back()->with('status', 'comment-thread-created')->with('created_thread_id', $thread->public_id);
    }

    private function loadThreadForPayload(CommentThread $thread): CommentThread
    {
        return $thread->load([
            'canvas:id,public_id,workspace_id,project_id',
            'creator:id,name',
            'guestIdentity:id,display_name',
            'assignee:id,public_id,name',
            'comments' => fn ($query) => $query->oldest()->with(['author:id,name', 'guestIdentity:id,display_name', 'mentions.mentionedUser:id,public_id', 'reactions', 'attachments.asset']),
        ]);
    }

    /**
     * One thread as review-surface JSON for realtime refreshes. Authorization is re-checked on every
     * request, so a reviewer who lost access after subscribing receives 403 instead of content.
     */
    public function showCommentThread(Request $request, CommentThread $commentThread, BuildReviewSurfaceState $buildReviewSurfaceState): JsonResponse
    {
        Gate::authorize('view', $commentThread);

        $this->loadThreadForPayload($commentThread);

        $lastRead = CommentThreadRead::query()
            ->where('user_id', $request->user()->id)
            ->where('comment_thread_id', $commentThread->id)
            ->value('last_read_at');

        return response()->json([
            'thread' => $buildReviewSurfaceState->threadPayload(
                $commentThread,
                $request->user(),
                ReviewAudience::Team,
                unread: $buildReviewSurfaceState->isUnread($commentThread, $request->user(), $lastRead ? Carbon::parse($lastRead) : null),
            ),
        ])->header('Cache-Control', 'no-store');
    }

    /**
     * Owner-facing Next steps (summary, reviewers, suggestions, activity). Requires permission to manage the canvas.
     */
    public function nextSteps(Canvas $canvas, BuildNextSteps $buildNextSteps): JsonResponse
    {
        Gate::authorize('update', $canvas);

        return response()->json($buildNextSteps->handle($canvas))->header('Cache-Control', 'no-store');
    }

    /**
     * Download a comment attachment; members who can view the thread only.
     */
    public function downloadCommentAttachment(CommentAttachment $attachment, AttachmentResponse $attachmentResponse): StreamedResponse
    {
        $attachment->loadMissing(['comment.thread', 'asset']);
        abort_if($attachment->comment === null || $attachment->comment->deleted_at !== null, 404);
        Gate::authorize('view', $attachment->comment->thread);

        return $attachmentResponse->make($attachment);
    }

    /**
     * Activity history of one thread (created, replies, status, assignment, visibility), members only.
     */
    public function commentThreadActivity(Request $request, CommentThread $commentThread, BuildThreadActivity $buildThreadActivity): JsonResponse
    {
        Gate::authorize('view', $commentThread);

        return response()->json(['activity' => $buildThreadActivity->handle($commentThread, $request->user())]);
    }

    /**
     * The renderer's "Comment left on" screenshot for a thread the member can view.
     */
    public function commentThreadScreenshot(CommentThread $commentThread, AttachmentResponse $attachmentResponse): StreamedResponse
    {
        Gate::authorize('view', $commentThread);

        return $attachmentResponse->screenshot($commentThread->screenshotAsset);
    }

    /**
     * Toggle the current member's emoji reaction on a comment they can see.
     */
    public function toggleCommentReaction(Request $request, Comment $comment, ToggleCommentReaction $toggle): JsonResponse
    {
        $comment->loadMissing('thread');
        Gate::authorize('view', $comment->thread);
        abort_if($comment->deleted_at !== null, 404);
        $validated = $request->validate(['emoji' => ['required', 'string', Rule::in(CommentReaction::ALLOWED)]]);

        return response()->json(['reacted' => $toggle->handle($comment, $request->user(), $validated['emoji'])]);
    }

    /**
     * Mark one thread as read for the current member (opening it in the sidebar).
     */
    public function markCommentThreadRead(Request $request, CommentThread $commentThread, MarkCommentThreadsRead $markRead): JsonResponse
    {
        Gate::authorize('view', $commentThread);
        $markRead->handle($request->user(), [$commentThread->id]);

        return response()->json(['read' => true]);
    }

    /**
     * "Mark all as read" for every thread on a canvas the current member can view.
     */
    public function markCanvasThreadsRead(Request $request, Canvas $canvas, MarkCommentThreadsRead $markRead): JsonResponse
    {
        Gate::authorize('view', $canvas);
        $markRead->handle($request->user(), $canvas->commentThreads()->pluck('id')->all());

        return response()->json(['read' => true]);
    }

    public function storeCommentReply(
        StoreCommentReplyRequest $request,
        CommentThread $commentThread,
        CreateCommentReply $createCommentReply,
    ): RedirectResponse {
        $createCommentReply->handle(
            thread: $commentThread,
            author: $request->user(),
            body: $request->validated('body'),
            visibility: $request->validated('visibility') ?? Comment::VISIBILITY_PUBLIC,
            attachments: array_values($request->file('attachments', [])),
        );

        return back()->with('status', 'comment-reply-created');
    }

    public function updateComment(UpdateCommentRequest $request, Comment $comment, UpdateComment $updateComment): RedirectResponse
    {
        try {
            $updateComment->handle(
                comment: $comment,
                actor: $request->user(),
                body: $request->validated('body'),
            );
        } catch (\InvalidArgumentException $exception) {
            throw ValidationException::withMessages([
                'body' => $exception->getMessage(),
            ]);
        }

        return back()->with('status', 'comment-updated');
    }

    public function deleteComment(Request $request, Comment $comment, DeleteComment $deleteComment): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('delete', $comment);

        $deleteComment->handle($comment, $request->user());

        return back()->with('status', 'comment-deleted');
    }

    public function updateCommentThreadStatus(
        UpdateCommentThreadStatusRequest $request,
        CommentThread $commentThread,
        UpdateCommentThreadStatus $updateCommentThreadStatus,
    ): RedirectResponse {
        try {
            $updateCommentThreadStatus->handle(
                thread: $commentThread,
                actor: $request->user(),
                status: $request->validated('status'),
            );
        } catch (\InvalidArgumentException $exception) {
            throw ValidationException::withMessages([
                'status' => $exception->getMessage(),
            ]);
        }

        return back()->with('status', 'comment-thread-status-updated');
    }

    /** Team-only or everyone, for one thread (members who may update it; guests never reach this route). */
    public function updateCommentThreadVisibility(Request $request, CommentThread $commentThread, UpdateCommentThreadVisibility $updateVisibility): RedirectResponse
    {
        Gate::authorize('update', $commentThread);
        $data = $request->validate(['visibility' => ['required', 'string', 'in:'.CommentThread::VISIBILITY_PUBLIC.','.CommentThread::VISIBILITY_TEAM]]);

        $updateVisibility->handle($commentThread, $request->user(), $data['visibility']);

        return back()->with('status', 'comment-thread-visibility-updated');
    }

    public function updateCommentThreadTriage(
        UpdateCommentThreadTriageRequest $request,
        CommentThread $commentThread,
        UpdateCommentThreadTriage $updateCommentThreadTriage,
    ): RedirectResponse {
        $assigneeId = $request->validated('assigned_to_user_id');
        $assignee = $assigneeId !== null
            ? User::query()->where('public_id', $assigneeId)->firstOrFail()
            : null;

        try {
            $updateCommentThreadTriage->handle(
                thread: $commentThread,
                actor: $request->user(),
                assignee: $assignee,
                priority: $request->validated('priority'),
                labels: $request->validated('labels', []),
                labelColors: $request->validated('label_colors', []),
            );
        } catch (\InvalidArgumentException $exception) {
            throw ValidationException::withMessages([
                'assigned_to_user_id' => $exception->getMessage(),
            ]);
        }

        return back()->with('status', 'comment-thread-triage-updated');
    }

    public function store(
        StoreCanvasRequest $request,
        Project $project,
        WebsiteUrlSafety $websiteUrlSafety,
        CreateWebsiteCanvas $createWebsiteCanvas,
    ): RedirectResponse {
        try {
            $safeUrl = $websiteUrlSafety->validate($request->string('source_url')->toString());
        } catch (UnsafeWebsiteUrlException $exception) {
            throw ValidationException::withMessages([
                'source_url' => $this->messageForUnsafeUrl($exception->reason),
            ]);
        }

        try {
            $createWebsiteCanvas->handle($project->workspace, $request->user(), $safeUrl, $request->validated('title'), $project);
        } catch (QuotaExceeded) {
            throw ValidationException::withMessages(['source_url' => 'This workspace has reached its canvas limit.']);
        }

        // Back to the project the canvas was created in (relative, so the session host never changes).
        return redirect()->to(route('projects.show', $project->public_id, false))->with('status', 'canvas-created');
    }

    public function storeGlobal(
        StoreCanvasRequest $request,
        Workspace $workspace,
        WebsiteUrlSafety $websiteUrlSafety,
        CreateWebsiteCanvas $createWebsiteCanvas,
    ): RedirectResponse {
        try {
            $safeUrl = $websiteUrlSafety->validate($request->string('source_url')->toString());
        } catch (UnsafeWebsiteUrlException $exception) {
            throw ValidationException::withMessages([
                'source_url' => $this->messageForUnsafeUrl($exception->reason),
            ]);
        }

        try {
            $createWebsiteCanvas->handle($workspace, $request->user(), $safeUrl, $request->validated('title'));
        } catch (QuotaExceeded) {
            throw ValidationException::withMessages(['source_url' => 'This workspace has reached its canvas limit.']);
        }

        return to_route('dashboard')->with('status', 'canvas-created');
    }

    public function archive(Request $request, Canvas $canvas, ArchiveCanvas $archiveCanvas): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('archive', $canvas);

        $archiveCanvas->handle($canvas, $request->user());

        return back()->with('status', 'canvas-archived');
    }

    public function destroy(Request $request, Canvas $canvas, DeleteCanvas $deleteCanvas): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('delete', $canvas);

        $deleteCanvas->handle($canvas, $request->user());

        return to_route('dashboard')->with('status', 'canvas-deleted');
    }

    public function restore(Request $request, Canvas $canvas, RestoreCanvas $restoreCanvas): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('restore', $canvas);

        $restoreCanvas->handle($canvas, $request->user());

        return to_route('dashboard')->with('status', 'canvas-restored');
    }

    public function move(Request $request, Canvas $canvas, MoveCanvas $moveCanvas): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('update', $canvas);

        $request->validate([
            'project_id' => 'nullable|string',
        ]);

        $projectId = $request->input('project_id');
        $project = null;

        if ($projectId) {
            $project = Project::where('public_id', $projectId)->firstOrFail();

            if (! Gate::forUser($request->user())->allows('view', $project)) {
                abort(403, 'You do not have permission to view the target project.');
            }

            if ($project->workspace_id !== $canvas->workspace_id) {
                abort(403, 'Cannot move canvas across workspaces.');
            }
        }

        $moveCanvas->handle($canvas, $project, $request->user());

        return back()->with('success', 'Canvas successfully moved.');
    }

    public function finishReview(StoreReviewDecisionRequest $request, Canvas $canvas, FinishCanvasReview $finishCanvasReview): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('update', $canvas);
        $versionId = $request->validated('canvas_version_id');
        $version = $versionId
            ? $canvas->versions()->where('public_id', $versionId)->firstOrFail()
            : null;

        $finishCanvasReview->handle(
            $canvas,
            $request->user(),
            ReviewDecisionOutcome::from($request->validated('decision')),
            $request->validated('note'),
            $version,
        );

        return back()->with('status', 'canvas-review-finished');
    }

    public function reopenReview(Request $request, Canvas $canvas, ReopenCanvasReview $reopenCanvasReview): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('update', $canvas);

        $reopenCanvasReview->handle($canvas, $request->user());

        return back()->with('status', 'canvas-review-reopened');
    }

    /**
     * Bulk actions from the sidebar's selection mode: change status, assign, set visibility, or delete.
     * Every thread is authorized individually; the response says how many were updated or skipped.
     */
    public function bulkUpdateCommentThreads(Request $request, Canvas $canvas, BulkUpdateCommentThreads $bulkUpdate): JsonResponse
    {
        Gate::forUser($request->user())->authorize('view', $canvas);

        $validated = $request->validate([
            'thread_ids' => ['required', 'array', 'min:1', 'max:'.BulkUpdateCommentThreads::MAX_THREADS],
            'thread_ids.*' => ['string', 'max:64'],
            'action' => ['required', Rule::in(['status', 'assign', 'visibility', 'delete'])],
            'status' => ['required_if:action,status', 'nullable', Rule::in(CommentThread::STATUSES)],
            'assignee_id' => ['nullable', 'string', 'max:64'],
            'visibility' => ['required_if:action,visibility', 'nullable', Rule::in([CommentThread::VISIBILITY_PUBLIC, CommentThread::VISIBILITY_TEAM])],
        ]);

        $assignee = null;
        if ($validated['action'] === 'assign' && ! empty($validated['assignee_id'])) {
            $assignee = User::query()->where('public_id', $validated['assignee_id'])->first();
            if ($assignee === null || ! $assignee->belongsToWorkspace($canvas->workspace)) {
                throw ValidationException::withMessages(['assignee_id' => 'Choose a member of this workspace.']);
            }
        }

        return response()->json($bulkUpdate->handle($canvas, $request->user(), $validated['thread_ids'], $validated['action'], [
            'status' => $validated['status'] ?? null,
            'assignee' => $assignee,
            'visibility' => $validated['visibility'] ?? null,
        ]));
    }

    /**
     * Who has opened this canvas and when (members and guests), for people who manage it.
     */
    public function viewers(Request $request, Canvas $canvas): JsonResponse
    {
        Gate::forUser($request->user())->authorize('update', $canvas);

        $views = CanvasView::query()
            ->where('canvas_id', $canvas->id)
            ->with(['user:id,public_id,name,email', 'guestIdentity:id,public_id,display_name,email'])
            ->orderByDesc('last_viewed_at')
            ->limit(50)
            ->get();

        return response()->json([
            'viewers' => $views->map(function (CanvasView $view) use ($request): ?array {
                $name = $view->user?->name ?? $view->guestIdentity?->display_name;
                if ($name === null) {
                    return null;
                }

                return [
                    'id' => $view->user?->public_id ?? $view->guestIdentity?->public_id,
                    'name' => $view->user?->is($request->user()) ? $name.' (You)' : $name,
                    'email' => $view->user?->email ?? $view->guestIdentity?->email,
                    'initials' => collect(preg_split('/\s+/', trim($name)))->filter()->take(2)->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))->implode(''),
                    'isGuest' => $view->user_id === null,
                    'lastViewedAt' => $view->last_viewed_at->toISOString(),
                ];
            })->filter()->values(),
        ]);
    }

    private function authorizedReviewViewer(Request $request, Canvas $canvas): ?User
    {
        $user = $request->user();

        if ($user === null || Gate::forUser($user)->denies('view', $canvas)) {
            return null;
        }

        return $user;
    }

    private function messageForUnsafeUrl(string $reason): string
    {
        return (new UnsafeWebsiteUrlException($reason))->userMessage();
    }

    private function canRefreshFixtureIframeCompatibility(Request $request, Canvas $canvas): bool
    {
        $canvas->loadMissing('project.workspace');

        return $this->isLocalFixtureRefreshEnvironment()
            && in_array(strtolower((string) parse_url($canvas->normalized_url, PHP_URL_HOST)), ['127.0.0.1', 'localhost'], true)
            && Gate::forUser($request->user())->allows('update', $canvas);
    }

    private function isLocalFixtureRefreshEnvironment(): bool
    {
        return app()->environment(['local', 'testing']);
    }
}
