<?php

namespace App\Http\Controllers\Canvases;

use App\Domain\Canvases\Actions\ArchiveCanvas;
use App\Domain\Canvases\Actions\BuildReviewSurfaceState;
use App\Domain\Canvases\Actions\CreateWebsiteCanvas;
use App\Domain\Canvases\Actions\RestoreCanvas;
use App\Domain\Canvases\Actions\StoreDirectIframeCompatibility;
use App\Domain\Canvases\Actions\StoreLocalFixtureIframeCompatibility;
use App\Domain\Canvases\Services\ProxyPreviewRenderer;
use App\Domain\Canvases\Services\UnsafeWebsiteUrlException;
use App\Domain\Canvases\Services\WebsiteUrlSafety;
use App\Domain\Comments\Actions\CreateCommentReply;
use App\Domain\Comments\Actions\CreateCommentThread;
use App\Domain\Comments\Actions\DeleteComment;
use App\Domain\Comments\Actions\UpdateComment;
use App\Domain\Comments\Actions\UpdateCommentThreadStatus;
use App\Domain\Comments\Actions\UpdateCommentThreadTriage;
use App\Http\Controllers\Controller;
use App\Http\Requests\Canvases\StoreCanvasRequest;
use App\Http\Requests\Comments\StoreCommentReplyRequest;
use App\Http\Requests\Comments\StoreCommentThreadRequest;
use App\Http\Requests\Comments\UpdateCommentRequest;
use App\Http\Requests\Comments\UpdateCommentThreadStatusRequest;
use App\Http\Requests\Comments\UpdateCommentThreadTriageRequest;
use App\Models\Canvas;
use App\Models\Comment;
use App\Models\CommentThread;
use App\Models\Project;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

class CanvasController extends Controller
{
    public function show(Request $request, Canvas $canvas): Response
    {
        Gate::forUser($request->user())->authorize('view', $canvas);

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
                'project' => [
                    'id' => $canvas->project->public_id,
                    'name' => $canvas->project->name,
                ],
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

    public function review(Request $request, Canvas $canvas, BuildReviewSurfaceState $buildReviewSurfaceState): Response
    {
        Gate::forUser($request->user())->authorize('view', $canvas);

        $canvas->load([
            'project:id,public_id,workspace_id,name',
            'workspace:id,public_id,name',
            'renderJobs' => fn ($query) => $query
                ->latest()
                ->limit(1)
                ->select(['id', 'public_id', 'canvas_id', 'type', 'status', 'target_url', 'error_code', 'safe_message', 'result', 'created_at', 'started_at', 'finished_at']),
        ]);

        $latestRenderJob = $canvas->renderJobs->first();

        $review = $buildReviewSurfaceState->handle(
            canvas: $canvas,
            latestRenderJob: $latestRenderJob,
            threadFilter: (string) $request->query('thread_filter', 'all'),
            highlightedThreadId: $request->query('thread') !== null ? (string) $request->query('thread') : null,
            threadSort: (string) $request->query('thread_sort', 'latest'),
            viewer: $request->user(),
        );
        $review['capabilities'] = [
            'refreshFixtureIframe' => $this->canRefreshFixtureIframeCompatibility($request, $canvas),
            'refreshPublicIframe' => Gate::forUser($request->user())->allows('update', $canvas),
        ];

        return Inertia::render('canvases/review', [
            'canvas' => [
                'id' => $canvas->public_id,
                'title' => $canvas->title,
                'status' => $canvas->status,
                'sourceUrl' => $canvas->source_url,
                'normalizedUrl' => $canvas->normalized_url,
                'project' => [
                    'id' => $canvas->project->public_id,
                    'name' => $canvas->project->name,
                ],
                'workspace' => [
                    'id' => $canvas->workspace->public_id,
                    'name' => $canvas->workspace->name,
                ],
                'review' => $review,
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

        try {
            $storeDirectIframeCompatibility->handle($canvas, $request->getSchemeAndHttpHost());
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
            ->header('Content-Security-Policy', "default-src * data: blob: 'unsafe-inline' 'unsafe-eval'; frame-ancestors 'self';");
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
    ): RedirectResponse {
        $createCommentThread->handle(
            canvas: $canvas,
            author: $request->user(),
            anchor: $request->validated('anchor'),
            body: $request->validated('body'),
            title: $request->validated('title'),
        );

        return back()->with('status', 'comment-thread-created');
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

        $createWebsiteCanvas->handle($project, $request->user(), $safeUrl, $request->validated('title'));

        return to_route('dashboard')->with('status', 'canvas-created');
    }

    public function archive(Request $request, Canvas $canvas, ArchiveCanvas $archiveCanvas): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('archive', $canvas);

        $archiveCanvas->handle($canvas);

        return to_route('dashboard')->with('status', 'canvas-archived');
    }

    public function restore(Request $request, Canvas $canvas, RestoreCanvas $restoreCanvas): RedirectResponse
    {
        Gate::forUser($request->user())->authorize('restore', $canvas);

        $restoreCanvas->handle($canvas);

        return to_route('dashboard')->with('status', 'canvas-restored');
    }

    private function messageForUnsafeUrl(string $reason): string
    {
        return match ($reason) {
            'empty_url' => 'Enter a website URL.',
            'invalid_url' => 'Enter a valid absolute website URL.',
            'unsupported_scheme' => 'Only HTTP and HTTPS website URLs are supported.',
            'credentials_not_allowed' => 'Website URLs cannot contain usernames or passwords.',
            'unsupported_port' => 'Only standard HTTP and HTTPS ports are supported.',
            'host_not_resolved' => 'The website host could not be resolved.',
            'blocked_ip_range' => 'This website resolves to a private or reserved network address.',
            default => 'This website URL is not safe to review.',
        };
    }

    private function canRefreshFixtureIframeCompatibility(Request $request, Canvas $canvas): bool
    {
        $canvas->loadMissing('project.workspace');

        return $this->isLocalFixtureRefreshEnvironment()
            && Gate::forUser($request->user())->allows('update', $canvas);
    }

    private function isLocalFixtureRefreshEnvironment(): bool
    {
        return app()->environment(['local', 'testing']);
    }
}
