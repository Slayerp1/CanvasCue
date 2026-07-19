<?php

namespace App\Domain\Comments\Actions;

use App\Models\Comment;
use App\Models\CommentThread;
use App\Models\User;
use InvalidArgumentException;

class CreateCommentReply
{
    public function handle(CommentThread $thread, User $author, string $body): Comment
    {
        $thread->loadMissing('canvas');
        $body = trim($body);

        if ($body === '') {
            throw new InvalidArgumentException('Reply body is required.');
        }

        return $thread->comments()->create([
            'workspace_id' => $thread->workspace_id,
            'author_user_id' => $author->id,
            'body' => $body,
            'metadata' => [
                'kind' => 'thread_reply',
            ],
        ]);
    }
}
