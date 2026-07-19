<?php

namespace App\Domain\Comments\Actions;

use App\Domain\Activity\Actions\RecordActivity;
use App\Domain\Canvases\Actions\BuildReviewSurfaceState;
use App\Events\CommentUpdated;
use App\Models\Comment;
use App\Models\User;
use InvalidArgumentException;

class UpdateComment
{
    public function __construct(private readonly RecordActivity $recordActivity) {}

    public function handle(Comment $comment, User $actor, string $body): Comment
    {
        $body = trim($body);

        if ($body === '') {
            throw new InvalidArgumentException('Comment body is required.');
        }

        $comment->forceFill([
            'body' => $body,
            'edited_at' => now(),
        ])->save();

        $comment->loadMissing('thread');

        $this->recordActivity->handle($comment->workspace_id, $actor, $comment, 'comment.updated', [
            'thread_public_id' => $comment->thread->public_id,
            'comment_public_id' => $comment->public_id,
        ]);

        $comment->thread->loadMissing('canvas');
        $payload = app(BuildReviewSurfaceState::class)
            ->commentPayload($comment, null);

        CommentUpdated::dispatch(
            $comment,
            $comment->thread->public_id,
            $comment->thread->canvas->public_id,
            $payload
        );

        return $comment->refresh();
    }
}
