<?php

namespace App\Domain\Comments\Actions;

use App\Domain\Activity\Actions\RecordActivity;
use App\Domain\Analytics\Actions\RecordProductAnalyticsEvent;
use App\Domain\Analytics\Enums\ProductAnalyticsEventName;
use App\Domain\Canvases\Actions\BuildReviewSurfaceState;
use App\Domain\LinkScanner\QueueAutomaticLinkScan;
use App\Domain\Notifications\Actions\NotifyCommentThreadParticipants;
use App\Events\CommentThreadCreated;
use App\Models\Canvas;
use App\Models\CanvasVersion;
use App\Models\Comment;
use App\Models\CommentThread;
use App\Models\GuestIdentity;
use App\Models\User;
use Illuminate\Broadcasting\BroadcastException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Throwable;

class CreateCommentThread
{
    public function __construct(
        private readonly RecordActivity $recordActivity,
        private readonly RecordCommentMentions $recordCommentMentions,
        private readonly NotifyCommentThreadParticipants $notifyCommentThreadParticipants,
        private readonly RecordProductAnalyticsEvent $recordAnalytics,
        private readonly StoreCommentAttachments $storeAttachments,
        private readonly QueueCommentScreenshot $queueScreenshot,
    ) {}

    public function handle(Canvas $canvas, User|GuestIdentity $author, array $anchor, string $body, ?string $title = null, ?CanvasVersion $version = null, array $labels = [], string $visibility = CommentThread::VISIBILITY_PUBLIC, array $attachments = [], ?array $suggestion = null): CommentThread
    {
        // Guests can only ever author public feedback; team-only threads are a member capability.
        if ($author instanceof GuestIdentity || ! in_array($visibility, [CommentThread::VISIBILITY_PUBLIC, CommentThread::VISIBILITY_TEAM], true)) {
            $visibility = CommentThread::VISIBILITY_PUBLIC;
        }

        abort_if($author instanceof GuestIdentity && $author->canvas_id !== $canvas->id, 404);
        abort_if($version !== null && $version->canvas_id !== $canvas->id, 404);

        $canvas->loadMissing('project');
        $normalizedAnchor = $this->normalizeAnchor($anchor);
        $body = trim($body);
        $suggestion = $this->cleanSuggestion($suggestion);
        if ($body === '' && $suggestion !== null) {
            $body = 'Suggested a text change.';
        }

        if ($body === '') {
            throw new InvalidArgumentException('Comment body is required.');
        }

        $latestVersion = $canvas->versions()->orderByDesc('version_number')->first();
        $version = $version ?? $latestVersion;

        // Older versions are closed for new threads (replies still work); feedback goes on the latest round.
        if ($version !== null && $latestVersion !== null && $version->id !== $latestVersion->id) {
            throw ValidationException::withMessages([
                'canvas_version_id' => 'This version is closed for new comments. Switch to the latest version, or reply to an existing comment.',
            ]);
        }
        $cleanLabels = array_values(array_filter(array_unique(array_map('trim', $labels))));

        [$thread, $mentionedUsers, $properties] = DB::transaction(function () use ($canvas, $author, $normalizedAnchor, $body, $title, $version, $cleanLabels, $visibility, $attachments, $suggestion): array {
            $thread = CommentThread::query()->create([
                'workspace_id' => $canvas->workspace_id,
                'project_id' => $canvas->project_id,
                'canvas_id' => $canvas->id,
                'canvas_version_id' => $version?->id,
                'created_by_user_id' => $author instanceof User ? $author->id : null,
                'guest_identity_id' => $author instanceof GuestIdentity ? $author->id : null,
                'status' => CommentThread::STATUS_OPEN,
                'visibility' => $visibility,
                'title' => $title ? trim($title) : null,
                'labels' => $cleanLabels,
                'anchor' => $normalizedAnchor,
            ]);

            $comment = $thread->comments()->create([
                'workspace_id' => $canvas->workspace_id,
                'author_user_id' => $author instanceof User ? $author->id : null,
                'guest_identity_id' => $author instanceof GuestIdentity ? $author->id : null,
                'body' => $body,
                'visibility' => $visibility === CommentThread::VISIBILITY_TEAM ? Comment::VISIBILITY_TEAM : Comment::VISIBILITY_PUBLIC,
                'metadata' => array_filter([
                    'kind' => 'thread_initial_comment',
                    // "Suggest text changes": the page's original text and the proposed replacement.
                    'suggestion' => $suggestion,
                ]),
            ]);

            if ($attachments !== []) {
                $this->storeAttachments->handle($comment, $author, $attachments);
            }

            $mentionedUsers = $author instanceof User
                ? $this->recordCommentMentions->handle($comment, $author)
                : collect();

            $properties = [
                'canvas_public_id' => $canvas->public_id,
                'thread_public_id' => $thread->public_id,
                'comment_public_id' => $comment->public_id,
            ];

            $this->recordActivity->handle($canvas->workspace_id, $author, $thread, 'comment_thread.created', $properties);

            return [$thread, $mentionedUsers, $properties];
        });

        $this->recordAnalytics->recordBestEffort(
            $canvas->workspace,
            $author,
            ProductAnalyticsEventName::CommentThreadCreated,
            ['actor_type' => $author instanceof User ? 'member' : 'guest'],
        );

        try {
            if ($author instanceof GuestIdentity) {
                $this->notifyCommentThreadParticipants->handle($thread, $author, 'comment_thread.created', $properties);
            } elseif ($mentionedUsers->isNotEmpty()) {
                $this->notifyCommentThreadParticipants->handle($thread, $author, 'comment.mentioned', $properties, $mentionedUsers);
            }
        } catch (Throwable $exception) {
            report($exception);
        }

        try {
            $this->queueScreenshot->handle($thread);
        } catch (Throwable $exception) {
            report($exception); // screenshots are best-effort context
        }

        // The first comment on a page scans that page's links too (best effort, throttled).
        $path = data_get($normalizedAnchor, 'route.path');
        if (is_string($path) && $path !== '' && $canvas->serverMayFetch()) {
            rescue(function () use ($canvas, $path): void {
                $onPage = CommentThread::query()->withoutGlobalScopes()->where('canvas_id', $canvas->id)->where('anchor->route->path', $path)->count();
                if ($onPage === 1) {
                    app(QueueAutomaticLinkScan::class)->handle($canvas);
                }
            }, report: true);
        }

        $payload = app(BuildReviewSurfaceState::class)
            ->threadPayload($thread->load(['canvas', 'guestIdentity', 'comments.guestIdentity']), null);

        try {
            // The author's own review page already shows the thread from the create response; when it
            // sends its socket id (X-Socket-ID), skip that socket so it does not refetch and reload.
            $event = new CommentThreadCreated($thread, $payload);
            $event->dontBroadcastToCurrentUser();
            event($event);
        } catch (BroadcastException $exception) {
            // Realtime is an enhancement; a missing local Reverb/Pusher server
            // must not prevent the committed comment from being returned.
            report($exception);
        }

        return $thread;
    }

    private function normalizeAnchor(array $anchor): array
    {
        $x = data_get($anchor, 'normalized.x');
        $y = data_get($anchor, 'normalized.y');
        $viewportWidth = data_get($anchor, 'viewport.width');
        $viewportHeight = data_get($anchor, 'viewport.height');

        if (! is_numeric($x) || ! is_numeric($y) || ! is_numeric($viewportWidth) || ! is_numeric($viewportHeight)) {
            throw new InvalidArgumentException('Anchor normalized coordinates and viewport are required.');
        }

        $selector = data_get($anchor, 'selection.selector');
        $element = is_string($selector) && trim($selector) !== ''
            ? [
                'selector' => mb_substr(trim($selector), 0, 1024),
                'offset' => [
                    'x' => $this->clampCoordinate((float) (data_get($anchor, 'selection.offset.x') ?? 0.5)),
                    'y' => $this->clampCoordinate((float) (data_get($anchor, 'selection.offset.y') ?? 0.5)),
                ],
                'text' => is_string(data_get($anchor, 'selection.text')) ? mb_substr(trim((string) data_get($anchor, 'selection.text')), 0, 300) : null,
            ]
            : null;
        $documentX = data_get($anchor, 'selection.document.x');
        $documentY = data_get($anchor, 'selection.document.y');
        $document = is_numeric($documentX) && is_numeric($documentY)
            ? ['x' => max(0, (int) round((float) $documentX)), 'y' => max(0, (int) round((float) $documentY))]
            : null;

        // Keep every anchor strategy (AGENTS.md): element + offset, document point, normalized viewport point.
        return [
            'schemaVersion' => 2,
            'strategy' => $element !== null ? 'element_offset' : 'viewport_normalized',
            'element' => $element,
            'document' => $document,
            'client' => is_array(data_get($anchor, 'client')) ? [
                'browser' => is_string(data_get($anchor, 'client.browser')) ? mb_substr((string) data_get($anchor, 'client.browser'), 0, 60) : null,
                'os' => is_string(data_get($anchor, 'client.os')) ? mb_substr((string) data_get($anchor, 'client.os'), 0, 60) : null,
                'device' => in_array(data_get($anchor, 'client.device'), ['desktop', 'tablet', 'mobile'], true) ? data_get($anchor, 'client.device') : null,
            ] : null,
            'normalized' => [
                'x' => $this->clampCoordinate((float) $x),
                'y' => $this->clampCoordinate((float) $y),
            ],
            'viewport' => array_filter([
                'width' => max(1, (int) round((float) $viewportWidth)),
                'height' => max(1, (int) round((float) $viewportHeight)),
                'mode' => in_array(data_get($anchor, 'viewport.mode'), ['desktop', 'tablet', 'mobile'], true) ? data_get($anchor, 'viewport.mode') : null,
            ], fn ($value) => $value !== null),
            'route' => [
                'path' => is_string(data_get($anchor, 'route.path')) ? data_get($anchor, 'route.path') : null,
                'title' => is_string(data_get($anchor, 'route.title')) ? data_get($anchor, 'route.title') : null,
            ],
            'scroll' => [
                'x' => max(0, (int) round((float) (data_get($anchor, 'scroll.x') ?? 0))),
                'y' => max(0, (int) round((float) (data_get($anchor, 'scroll.y') ?? 0))),
            ],
        ];
    }

    private function clampCoordinate(float $value): float
    {
        return round(min(max($value, 0), 1), 4);
    }

    /**
     * @return array{original: string, suggested: string}|null
     */
    private function cleanSuggestion(?array $suggestion): ?array
    {
        if ($suggestion === null) {
            return null;
        }

        $original = mb_substr(trim((string) ($suggestion['original'] ?? '')), 0, 2000);
        $suggested = mb_substr(trim((string) ($suggestion['suggested'] ?? '')), 0, 2000);

        return $original !== '' && $suggested !== '' && $original !== $suggested
            ? ['original' => $original, 'suggested' => $suggested]
            : null;
    }
}
