<?php

namespace App\Domain\Comments\Actions;

use App\Domain\Activity\Actions\RecordActivity;
use App\Domain\Canvases\Actions\BuildReviewSurfaceState;
use App\Domain\Notifications\Actions\NotifyCommentThreadParticipants;
use App\Events\CommentThreadStatusUpdated;
use App\Models\CommentThread;
use App\Models\User;
use InvalidArgumentException;

class UpdateCommentThreadStatus
{
    public function __construct(
        private readonly RecordActivity $recordActivity,
        private readonly NotifyCommentThreadParticipants $notifyCommentThreadParticipants,
    ) {}

    /**
     * @var array<string, array<int, string>>
     */
    private array $allowedTransitions = [
        CommentThread::STATUS_OPEN => [
            CommentThread::STATUS_IN_PROGRESS,
            CommentThread::STATUS_RESOLVED,
        ],
        CommentThread::STATUS_IN_PROGRESS => [
            CommentThread::STATUS_IN_REVIEW,
            CommentThread::STATUS_RESOLVED,
        ],
        CommentThread::STATUS_IN_REVIEW => [
            CommentThread::STATUS_RESOLVED,
        ],
        CommentThread::STATUS_RESOLVED => [
            CommentThread::STATUS_OPEN,
        ],
    ];

    public function handle(CommentThread $thread, User $actor, string $status): CommentThread
    {
        if (! in_array($status, CommentThread::STATUSES, true)) {
            throw new InvalidArgumentException('Unsupported comment thread status.');
        }

        if ($thread->status === $status) {
            return $thread;
        }

        if (! in_array($status, $this->allowedTransitions[$thread->status] ?? [], true)) {
            throw new InvalidArgumentException('Unsupported comment thread status transition.');
        }

        $previousStatus = $thread->status;

        $thread->forceFill([
            'status' => $status,
            'resolved_at' => $status === CommentThread::STATUS_RESOLVED ? now() : null,
        ])->save();

        $properties = [
            'thread_public_id' => $thread->public_id,
            'previous_status' => $previousStatus,
            'status' => $status,
        ];

        $this->recordActivity->handle($thread->workspace_id, $actor, $thread, 'comment_thread.status_updated', $properties);
        $this->notifyCommentThreadParticipants->handle($thread, $actor, 'comment_thread.status_updated', $properties);

        $thread->loadMissing(['canvas', 'comments']);
        $payload = app(BuildReviewSurfaceState::class)
            ->threadPayload($thread, null);

        CommentThreadStatusUpdated::dispatch(
            $thread,
            $thread->canvas->public_id,
            $payload
        );

        return $thread->refresh();
    }
}
