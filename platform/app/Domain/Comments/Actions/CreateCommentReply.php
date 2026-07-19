<?php

namespace App\Domain\Comments\Actions;

use App\Domain\Activity\Actions\RecordActivity;
use App\Models\Comment;
use App\Models\CommentThread;
use App\Models\User;
use InvalidArgumentException;

class CreateCommentReply
{
    public function __construct(private readonly RecordActivity $recordActivity) {}

    public function handle(CommentThread $thread, User $author, string $body): Comment
    {
        $thread->loadMissing('canvas');
        $body = trim($body);

        if ($body === '') {
            throw new InvalidArgumentException('Reply body is required.');
        }

        $comment = $thread->comments()->create([
            'workspace_id' => $thread->workspace_id,
            'author_user_id' => $author->id,
            'body' => $body,
            'metadata' => [
                'kind' => 'thread_reply',
            ],
        ]);

        $this->recordActivity->handle($thread->workspace_id, $author, $comment, 'comment.created', [
            'thread_public_id' => $thread->public_id,
            'comment_public_id' => $comment->public_id,
        ]);

        return $comment;
    }
}
