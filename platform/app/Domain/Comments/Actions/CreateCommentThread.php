<?php

namespace App\Domain\Comments\Actions;

use App\Domain\Activity\Actions\RecordActivity;
use App\Domain\Canvases\Actions\BuildReviewSurfaceState;
use App\Domain\Notifications\Actions\NotifyCommentThreadParticipants;
use App\Events\CommentThreadCreated;
use App\Models\Canvas;
use App\Models\CanvasVersion;
use App\Models\CommentThread;
use App\Models\User;
use Illuminate\Broadcasting\BroadcastException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class CreateCommentThread
{
    public function __construct(
        private readonly RecordActivity $recordActivity,
        private readonly RecordCommentMentions $recordCommentMentions,
        private readonly NotifyCommentThreadParticipants $notifyCommentThreadParticipants,
    ) {}

    public function handle(Canvas $canvas, User $author, array $anchor, string $body, ?string $title = null, ?CanvasVersion $version = null, array $labels = []): CommentThread
    {
        $canvas->loadMissing('project');
        $normalizedAnchor = $this->normalizeAnchor($anchor);
        $body = trim($body);

        if ($body === '') {
            throw new InvalidArgumentException('Comment body is required.');
        }

        $version = $version ?? $canvas->versions()->orderByDesc('version_number')->first();
        $cleanLabels = array_values(array_filter(array_unique(array_map('trim', $labels))));

        return DB::transaction(function () use ($canvas, $author, $normalizedAnchor, $body, $title, $version, $cleanLabels): CommentThread {
            $thread = CommentThread::query()->create([
                'workspace_id' => $canvas->workspace_id,
                'project_id' => $canvas->project_id,
                'canvas_id' => $canvas->id,
                'canvas_version_id' => $version?->id,
                'created_by_user_id' => $author->id,
                'status' => CommentThread::STATUS_OPEN,
                'title' => $title ? trim($title) : null,
                'labels' => $cleanLabels,
                'anchor' => $normalizedAnchor,
            ]);

            $comment = $thread->comments()->create([
                'workspace_id' => $canvas->workspace_id,
                'author_user_id' => $author->id,
                'body' => $body,
                'metadata' => [
                    'kind' => 'thread_initial_comment',
                ],
            ]);

            $mentionedUsers = $this->recordCommentMentions->handle($comment, $author);

            $properties = [
                'canvas_public_id' => $canvas->public_id,
                'thread_public_id' => $thread->public_id,
                'comment_public_id' => $comment->public_id,
            ];

            $this->recordActivity->handle($canvas->workspace_id, $author, $thread, 'comment_thread.created', $properties);

            if ($mentionedUsers->isNotEmpty()) {
                $this->notifyCommentThreadParticipants->handle($thread, $author, 'comment.mentioned', $properties, $mentionedUsers);
            }

            $payload = app(BuildReviewSurfaceState::class)
                ->threadPayload($thread->load('comments'), null);

            try {
                CommentThreadCreated::dispatch($thread, $canvas->public_id, $payload);
            } catch (BroadcastException $exception) {
                // Realtime is an enhancement; a missing local Reverb/Pusher server
                // must not prevent the comment from being persisted.
                report($exception);
            }

            return $thread;
        });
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

        return [
            'schemaVersion' => 1,
            'strategy' => 'viewport_normalized',
            'normalized' => [
                'x' => $this->clampCoordinate((float) $x),
                'y' => $this->clampCoordinate((float) $y),
            ],
            'viewport' => [
                'width' => max(1, (int) round((float) $viewportWidth)),
                'height' => max(1, (int) round((float) $viewportHeight)),
            ],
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
}
