<?php

namespace App\Domain\Comments\Actions;

use App\Domain\Activity\Actions\RecordActivity;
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

        return $comment->refresh();
    }
}
