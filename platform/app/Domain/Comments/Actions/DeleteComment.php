<?php

namespace App\Domain\Comments\Actions;

use App\Domain\Activity\Actions\RecordActivity;
use App\Domain\Canvases\Actions\BuildReviewSurfaceState;
use App\Events\CommentDeleted;
use App\Models\Comment;
use App\Models\User;

class DeleteComment
{
    public function __construct(private readonly RecordActivity $recordActivity) {}

    public function handle(Comment $comment, User $actor): Comment
    {
        $metadata = $comment->metadata ?? [];
        $metadata['deleted_by_user_id'] = $actor->id;
        $metadata['deleted_at'] = now()->toISOString();

        $comment->forceFill([
            'body' => '',
            'metadata' => $metadata,
            'deleted_at' => now(),
        ])->save();

        $comment->loadMissing('thread');

        $this->recordActivity->handle($comment->workspace_id, $actor, $comment, 'comment.deleted', [
            'thread_public_id' => $comment->thread->public_id,
            'comment_public_id' => $comment->public_id,
        ]);

        $comment->thread->loadMissing('canvas');
        $payload = app(BuildReviewSurfaceState::class)
            ->commentPayload($comment, null);

        CommentDeleted::dispatch(
            $comment,
            $comment->thread->public_id,
            $comment->thread->canvas->public_id,
            $payload
        );

        return $comment->refresh();
    }
}
