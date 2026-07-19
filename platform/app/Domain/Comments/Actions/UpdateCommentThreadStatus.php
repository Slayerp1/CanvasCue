<?php

namespace App\Domain\Comments\Actions;

use App\Models\CommentThread;
use App\Models\User;
use InvalidArgumentException;

class UpdateCommentThreadStatus
{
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

        $thread->forceFill([
            'status' => $status,
            'resolved_at' => $status === CommentThread::STATUS_RESOLVED ? now() : null,
        ])->save();

        return $thread->refresh();
    }
}
