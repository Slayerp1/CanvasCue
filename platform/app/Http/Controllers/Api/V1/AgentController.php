<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Agents\AgentThreadPayload;
use App\Domain\Comments\Actions\CreateCommentReply;
use App\Domain\Comments\Actions\UpdateCommentThreadStatus;
use App\Domain\Comments\Services\AttachmentResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\Comments\StoreCommentReplyRequest;
use App\Http\Requests\Comments\UpdateCommentThreadStatusRequest;
use App\Models\Canvas;
use App\Models\Comment;
use App\Models\CommentAttachment;
use App\Models\CommentThread;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Agent API (ADR-008): lets AI coding agents read a canvas's feedback, reply, and change status,
 * using a personal access token. Every request is authorized with the same policies as the app.
 */
class AgentController extends Controller
{
    public function __construct(private readonly AgentThreadPayload $payload) {}

    /** Canvases the token's user can view, newest activity first. Optional ?search= on title or URL. */
    public function canvases(Request $request): JsonResponse
    {
        $validated = $request->validate(['search' => ['nullable', 'string', 'max:120']]);
        $user = $request->user();
        $search = trim((string) ($validated['search'] ?? ''));

        $canvases = Canvas::query()
            ->whereIn('workspace_id', $user->workspaceMemberships()->pluck('workspace_id'))
            ->whereNull('archived_at')
            ->when($search !== '', fn ($query) => $query->where(fn ($inner) => $inner
                ->where('title', 'like', '%'.addcslashes($search, '%_\\').'%')
                ->orWhere('normalized_url', 'like', '%'.addcslashes($search, '%_\\').'%')))
            ->with(['project:id,public_id,workspace_id,name,visibility', 'workspace:id,public_id,name'])
            ->withCount(['commentThreads as unresolved_count' => fn ($query) => $query->where('status', '!=', CommentThread::STATUS_RESOLVED)])
            ->latest('updated_at')
            ->limit(100)
            ->get()
            ->filter(fn (Canvas $canvas): bool => Gate::forUser($user)->allows('view', $canvas))
            ->values();

        return response()->json([
            'canvases' => $canvases->map(fn (Canvas $canvas): array => [
                'id' => $canvas->public_id,
                'title' => $canvas->title,
                'type' => $canvas->type,
                'url' => $canvas->type === Canvas::TYPE_WEBSITE ? $canvas->normalized_url : null,
                'workspace' => $canvas->workspace?->name,
                'project' => $canvas->project?->name,
                'unresolvedComments' => $canvas->unresolved_count,
                'reviewUrl' => route('canvases.review', $canvas->public_id),
            ])->all(),
        ]);
    }

    /** A canvas's comments on its latest version. ?status=unresolved (default) | all | open | in_progress | in_review | resolved */
    public function comments(Request $request, Canvas $canvas): JsonResponse
    {
        Gate::forUser($request->user())->authorize('view', $canvas);
        $validated = $request->validate([
            'status' => ['nullable', Rule::in(['unresolved', 'all', ...CommentThread::STATUSES])],
            'page' => ['nullable', 'string', 'max:2048'],
        ]);
        $status = $validated['status'] ?? 'unresolved';
        $version = $canvas->versions()->orderByDesc('version_number')->first();

        $threads = $canvas->commentThreads()
            ->when($version !== null, fn ($query) => $query->where('canvas_version_id', $version->id))
            ->when($status === 'unresolved', fn ($query) => $query->where('status', '!=', CommentThread::STATUS_RESOLVED))
            ->when(! in_array($status, ['unresolved', 'all'], true), fn ($query) => $query->where('status', $status))
            ->orderBy('id')
            ->limit(200)
            ->get()
            ->when(isset($validated['page']), fn ($threads) => $threads->filter(
                fn (CommentThread $thread): bool => rtrim((string) data_get($thread->anchor, 'route.path', '/'), '/') === rtrim((string) $validated['page'], '/'),
            ));

        return response()->json([
            'canvas' => ['id' => $canvas->public_id, 'title' => $canvas->title, 'type' => $canvas->type, 'versionNumber' => $version?->version_number],
            'comments' => $threads->map(fn (CommentThread $thread): array => $this->payload->make($thread))->values()->all(),
        ]);
    }

    public function show(Request $request, CommentThread $commentThread): JsonResponse
    {
        Gate::forUser($request->user())->authorize('view', $commentThread);

        return response()->json(['comment' => $this->payload->make($commentThread)]);
    }

    public function screenshot(Request $request, CommentThread $commentThread, AttachmentResponse $attachmentResponse): StreamedResponse
    {
        Gate::forUser($request->user())->authorize('view', $commentThread);

        return $attachmentResponse->screenshot($commentThread->screenshotAsset);
    }

    public function attachment(Request $request, CommentAttachment $attachment, AttachmentResponse $attachmentResponse): StreamedResponse
    {
        $attachment->loadMissing(['comment.thread', 'asset']);
        abort_if($attachment->comment === null || $attachment->comment->deleted_at !== null || $attachment->comment->thread === null, 404);
        Gate::forUser($request->user())->authorize('view', $attachment->comment->thread);

        return $attachmentResponse->make($attachment);
    }

    public function reply(StoreCommentReplyRequest $request, CommentThread $commentThread, CreateCommentReply $createCommentReply): JsonResponse
    {
        $createCommentReply->handle(
            thread: $commentThread,
            author: $request->user(),
            body: $request->validated('body'),
            visibility: $request->validated('visibility') ?? Comment::VISIBILITY_PUBLIC,
        );

        return response()->json(['comment' => $this->payload->make($commentThread->fresh())], 201);
    }

    public function status(UpdateCommentThreadStatusRequest $request, CommentThread $commentThread, UpdateCommentThreadStatus $updateStatus): JsonResponse
    {
        try {
            $updateStatus->handle(thread: $commentThread, actor: $request->user(), status: $request->validated('status'));
        } catch (\InvalidArgumentException) {
            throw ValidationException::withMessages(['status' => 'This comment cannot move to that status directly. Allowed next: '.implode(', ', $this->nextStatuses($commentThread->status)).'.']);
        }

        return response()->json(['comment' => $this->payload->make($commentThread->fresh())]);
    }

    /** @return list<string> */
    private function nextStatuses(string $status): array
    {
        return match ($status) {
            CommentThread::STATUS_OPEN => [CommentThread::STATUS_IN_PROGRESS, CommentThread::STATUS_RESOLVED],
            CommentThread::STATUS_IN_PROGRESS => [CommentThread::STATUS_IN_REVIEW, CommentThread::STATUS_RESOLVED],
            CommentThread::STATUS_IN_REVIEW => [CommentThread::STATUS_RESOLVED],
            default => [CommentThread::STATUS_OPEN],
        };
    }
}
