<?php

namespace App\Domain\Comments\Actions;

use App\Domain\Activity\Actions\RecordActivity;
use App\Domain\Canvases\Actions\BuildReviewSurfaceState;
use App\Events\CommentDeleted;
use App\Models\Comment;
use App\Models\GuestIdentity;
use App\Models\User;

class DeleteComment
{
    public function __construct(private readonly RecordActivity $recordActivity) {}

    public function handle(Comment $comment, User|GuestIdentity $actor): Comment
    {
        $metadata = $comment->metadata ?? [];
        if ($actor instanceof GuestIdentity) {
            $metadata['deleted_by_guest_identity_id'] = $actor->id;
        } else {
            $metadata['deleted_by_user_id'] = $actor->id;
        }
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

        $comment->loadMissing('thread.canvas');
        $payload = app(BuildReviewSurfaceState::class)
            ->commentPayload($comment, null);

        CommentDeleted::dispatch($comment, $payload);

        return $comment->refresh();
    }
}
