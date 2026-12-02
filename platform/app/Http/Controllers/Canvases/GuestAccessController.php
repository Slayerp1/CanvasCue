<?php

namespace App\Http\Controllers\Canvases;

use App\Domain\Canvases\Actions\BuildReviewSurfaceState;
use App\Domain\Canvases\Actions\FinishCanvasReview;
use App\Domain\Canvases\Actions\RecordCanvasView;
use App\Domain\Canvases\Enums\ReviewAudience;
use App\Domain\Canvases\Enums\ReviewDecisionOutcome;
use App\Domain\Canvases\Services\CanvasAssetResponse;
use App\Domain\Canvases\Services\GuestReviewAccess;
use App\Domain\Comments\Actions\CreateCommentReply;
use App\Domain\Comments\Actions\CreateCommentThread;
use App\Domain\Comments\Actions\DeleteComment;
use App\Domain\Comments\Actions\ToggleCommentReaction;
use App\Domain\Comments\Actions\UpdateComment;
use App\Domain\Comments\Services\AttachmentResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\Canvases\StoreReviewDecisionRequest;
use App\Http\Requests\Comments\StoreGuestCommentReplyRequest;
use App\Http\Requests\Comments\StoreGuestCommentThreadRequest;
use App\Models\Canvas;
use App\Models\Comment;
use App\Models\CommentAttachment;
use App\Models\CommentReaction;
use App\Models\CommentThread;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class GuestAccessController extends Controller
{
    public function show(Request $request, string $token, BuildReviewSurfaceState $buildReviewSurfaceState, GuestReviewAccess $guestAccess): Response|RedirectResponse
    {
        $canvas = $guestAccess->resolveCanvasOrFail($token);

        if ($canvas->password_hash && ! $request->session()->has('unlocked_canvas_'.$canvas->id)) {
            return Inertia::render('guest/unlock', [
                'token' => $token,
                'title' => $canvas->title,
            ]);
        }

        $canvas->load([
            'project:id,public_id,workspace_id,name',
            'workspace:id,public_id,name,settings',
            'versions' => fn ($query) => $query->orderByDesc('version_number'),
            'renderJobs' => fn ($query) => $query
                ->latest()
                ->limit(1)
                ->select(['id', 'public_id', 'canvas_id', 'type', 'status', 'target_url', 'error_code', 'safe_message', 'result', 'created_at', 'started_at', 'finished_at']),
        ]);

        $latestRenderJob = $canvas->renderJobs->first();
        $currentVersion = $canvas->versions->first();

        abort_if($currentVersion === null, 404, 'Version not found.');

        // Invited guests are known by their invitation, so they are recorded on every visit. Anyone opening
        // a share link stays anonymous until they give a name (the review page asks before their first
        // comment): an anonymous visit creates no identity and never counts as a reviewer.
        $invitation = $guestAccess->acceptInvitation($token);
        $identity = $guestAccess->identity($request, $canvas);
        if ($invitation !== null) {
            $identity = $guestAccess->identify(
                $request,
                $canvas,
                $identity?->display_name ?? GuestReviewAccess::PLACEHOLDER_NAME,
                $invitation->email ?? $identity?->email,
            );
        }
        if ($identity !== null) {
            rescue(fn () => app(RecordCanvasView::class)->handle($canvas, $identity), report: true);
        }

        $review = $buildReviewSurfaceState->handle(
            canvas: $canvas,
            latestRenderJob: $latestRenderJob,
            threadFilter: (string) $request->query('thread_filter', 'all'),
            highlightedThreadId: $request->query('thread') !== null ? (string) $request->query('thread') : null,
            threadSort: (string) $request->query('thread_sort', 'latest'),
            viewer: $guestAccess->acceptsGuestComments($canvas) ? $identity : null,
            version: $currentVersion,
            audience: ReviewAudience::Guest,
        );

        $review['capabilities'] = [
            'refreshFixtureIframe' => false,
            'refreshPublicIframe' => false,
            'manage' => false,
        ];

        $review['guest'] = [
            'name' => $identity !== null && ! $guestAccess->needsName($identity) ? $identity->display_name : null,
            'needsName' => $identity === null || $guestAccess->needsName($identity),
            // Same rule the comment endpoints enforce (GuestReviewAccess::assertCanComment).
            'canComment' => $guestAccess->acceptsGuestComments($canvas),
            'commentBlockReason' => $guestAccess->guestCommentBlockReason($canvas),
            'viewOnly' => false,
        ];

        return Inertia::render('canvases/review', [
            'canvas' => [
                'id' => $canvas->public_id,
                'title' => $canvas->title,
                'type' => $canvas->type,
                'extensionOnly' => $canvas->isExtensionOnly(),
                'asset' => app(CanvasAssetResponse::class)->payload($canvas, route('guest.canvases.asset', $token, false), $currentVersion, $canvas->workspace->guestAssetDownloadsEnabled()),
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
                'versions' => $canvas->versions->map(fn ($version) => [
                    'id' => $version->public_id,
                    'versionNumber' => $version->version_number,
                    'name' => $version->name,
                    'status' => $version->status,
                    'createdAt' => $version->created_at?->toISOString(),
                ])->values()->all(),
                'currentVersion' => [
                    'id' => $currentVersion->public_id,
                    'versionNumber' => $currentVersion->version_number,
                    'isLatest' => true,
                ],
                'review' => $review,
            ],
            'isGuest' => true,
            'guestToken' => $token,
        ]);
    }

    public function unlock(Request $request, string $token, GuestReviewAccess $guestAccess): RedirectResponse
    {
        $canvas = $guestAccess->resolveCanvasOrFail($token);

        $request->validate([
            'password' => ['required', 'string'],
        ]);

        if (! Hash::check($request->input('password'), $canvas->password_hash)) {
            throw ValidationException::withMessages([
                'password' => 'Incorrect password.',
            ]);
        }

        $request->session()->put('unlocked_canvas_'.$canvas->id, true);

        return redirect()->route('guest.canvases.show', ['token' => $token]);
    }

    public function identify(Request $request, string $token, GuestReviewAccess $guestAccess): RedirectResponse
    {
        $canvas = $guestAccess->resolveCanvasOrFail($token);

        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email:rfc', 'max:255'],
        ]);

        $guestAccess->identify(
            $request,
            $canvas,
            $request->string('name')->toString(),
            $request->filled('email') ? $request->string('email')->toString() : null,
        );

        return back();
    }

    public function storeThread(
        StoreGuestCommentThreadRequest $request,
        string $token,
        GuestReviewAccess $guestAccess,
        CreateCommentThread $createCommentThread,
        BuildReviewSurfaceState $buildReviewSurfaceState,
    ): RedirectResponse|JsonResponse {
        $canvas = $guestAccess->resolveCanvasOrFail($token);
        $identity = $guestAccess->assertCanComment($request, $canvas);
        $versionId = $request->validated('canvas_version_id');
        $version = $versionId
            ? $canvas->versions()->where('public_id', $versionId)->firstOrFail()
            : $canvas->versions()->orderByDesc('version_number')->first();

        $thread = $createCommentThread->handle(
            canvas: $canvas,
            author: $identity,
            anchor: $request->validated('anchor'),
            body: (string) ($request->validated('body') ?? ''),
            suggestion: $request->validated('suggestion'),
            title: $request->validated('title'),
            version: $version,
            attachments: array_values($request->file('attachments', [])),
        );

        // fetch() from the review page: return the guest-audience thread so the optimistic pin is
        // replaced without rebuilding the whole page. Guest payloads never include team-only content.
        if ($request->wantsJson() && ! $request->header('X-Inertia')) {
            $thread->load(['comments' => fn ($query) => $query->oldest()->with(['author:id,name', 'guestIdentity:id,display_name', 'reactions', 'attachments.asset'])]);

            return response()->json([
                'thread' => $buildReviewSurfaceState->threadPayload($thread, $identity, ReviewAudience::Guest),
            ], 201)->header('Cache-Control', 'no-store');
        }

        // The review page opens the new comment in the sidebar, like Pastel.
        return back()->with('status', 'comment-thread-created')->with('created_thread_id', $thread->public_id);
    }

    public function storeReply(
        StoreGuestCommentReplyRequest $request,
        string $token,
        string $thread,
        GuestReviewAccess $guestAccess,
        CreateCommentReply $createCommentReply,
    ): RedirectResponse {
        $canvas = $guestAccess->resolveCanvasOrFail($token);
        $identity = $guestAccess->assertCanComment($request, $canvas);
        $commentThread = $canvas->commentThreads()
            ->where('public_id', $thread)
            ->where('visibility', CommentThread::VISIBILITY_PUBLIC)
            ->firstOrFail();

        $createCommentReply->handle(
            $commentThread,
            $identity,
            $request->validated('body'),
            attachments: array_values($request->file('attachments', [])),
        );

        return back()->with('status', 'comment-reply-created');
    }

    public function updateComment(
        Request $request,
        string $token,
        string $comment,
        GuestReviewAccess $guestAccess,
        UpdateComment $updateComment,
    ): RedirectResponse {
        $canvas = $guestAccess->resolveCanvasOrFail($token);
        $identity = $guestAccess->assertCanComment($request, $canvas);
        $validated = $request->validate([
            'body' => ['required', 'string', 'min:1', 'max:5000'],
        ]);

        $updateComment->handle($guestAccess->ownedComment($canvas, $identity, $comment), $identity, $validated['body']);

        return back()->with('status', 'comment-updated');
    }

    public function destroyComment(
        Request $request,
        string $token,
        string $comment,
        GuestReviewAccess $guestAccess,
        DeleteComment $deleteComment,
    ): RedirectResponse {
        $canvas = $guestAccess->resolveCanvasOrFail($token);
        $identity = $guestAccess->assertCanComment($request, $canvas);

        $deleteComment->handle($guestAccess->ownedComment($canvas, $identity, $comment), $identity);

        return back()->with('status', 'comment-deleted');
    }

    public function downloadAttachment(
        Request $request,
        string $token,
        string $attachment,
        GuestReviewAccess $guestAccess,
        AttachmentResponse $attachmentResponse,
    ): StreamedResponse {
        $canvas = $guestAccess->resolveCanvasOrFail($token);
        $guestAccess->assertUnlocked($request, $canvas);

        // Only files on public, non-deleted comments in public threads of this canvas.
        $target = CommentAttachment::query()
            ->where('public_id', $attachment)
            ->whereHas('comment', fn ($query) => $query
                ->whereNull('deleted_at')
                ->where('visibility', Comment::VISIBILITY_PUBLIC)
                ->whereHas('thread', fn ($thread) => $thread->where('canvas_id', $canvas->id)->where('visibility', CommentThread::VISIBILITY_PUBLIC)))
            ->with('asset')
            ->firstOrFail();

        return $attachmentResponse->make($target);
    }

    /** The image/PDF reviewed on this guest link's canvas. */
    public function asset(Request $request, string $token, GuestReviewAccess $guestAccess, CanvasAssetResponse $assetResponse): StreamedResponse
    {
        $canvas = $guestAccess->resolveCanvasOrFail($token);
        $guestAccess->assertUnlocked($request, $canvas);

        // Guests always see the file (they review it), but downloading the original follows the workspace setting.
        $download = $request->boolean('download');
        abort_if($download && ! $canvas->workspace->guestAssetDownloadsEnabled(), 403, 'Downloads are turned off for this canvas.');

        return $assetResponse->make(
            $canvas,
            $request->filled('version') ? $request->integer('version') : null,
            $download,
            $request->query('image') !== null ? (string) $request->query('image') : null,
        );
    }

    public function threadScreenshot(
        Request $request,
        string $token,
        string $thread,
        GuestReviewAccess $guestAccess,
        AttachmentResponse $attachmentResponse,
    ): StreamedResponse {
        $canvas = $guestAccess->resolveCanvasOrFail($token);
        $guestAccess->assertUnlocked($request, $canvas);

        // Only public threads of this canvas.
        $target = CommentThread::query()
            ->where('public_id', $thread)
            ->where('canvas_id', $canvas->id)
            ->where('visibility', CommentThread::VISIBILITY_PUBLIC)
            ->with('screenshotAsset')
            ->firstOrFail();

        return $attachmentResponse->screenshot($target->screenshotAsset);
    }

    public function toggleCommentReaction(
        Request $request,
        string $token,
        string $comment,
        GuestReviewAccess $guestAccess,
        ToggleCommentReaction $toggle,
    ): JsonResponse {
        $canvas = $guestAccess->resolveCanvasOrFail($token);
        $identity = $guestAccess->assertCanComment($request, $canvas);
        $validated = $request->validate(['emoji' => ['required', 'string', Rule::in(CommentReaction::ALLOWED)]]);

        // Only public, non-deleted comments on public threads of this canvas.
        $target = Comment::query()
            ->where('public_id', $comment)
            ->whereNull('deleted_at')
            ->where('visibility', Comment::VISIBILITY_PUBLIC)
            ->whereHas('thread', fn ($query) => $query->where('canvas_id', $canvas->id)->where('visibility', CommentThread::VISIBILITY_PUBLIC))
            ->firstOrFail();

        return response()->json(['reacted' => $toggle->handle($target, $identity, $validated['emoji'])]);
    }

    public function finishReview(
        StoreReviewDecisionRequest $request,
        string $token,
        GuestReviewAccess $guestAccess,
        FinishCanvasReview $finishCanvasReview,
    ): RedirectResponse {
        $canvas = $guestAccess->resolveCanvasOrFail($token);
        $identity = $guestAccess->assertCanFinish($request, $canvas);
        $versionId = $request->validated('canvas_version_id');
        $version = $versionId
            ? $canvas->versions()->where('public_id', $versionId)->firstOrFail()
            : null;
        $finishCanvasReview->handle(
            $canvas,
            $identity,
            ReviewDecisionOutcome::from($request->validated('decision')),
            $request->validated('note'),
            $version,
        );

        return back()->with('status', 'canvas-review-finished');
    }
}
