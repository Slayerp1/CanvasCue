<?php

namespace App\Domain\Comments\Actions;

use App\Models\Comment;
use App\Models\User;
use InvalidArgumentException;

class UpdateComment
{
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

        return $comment->refresh();
    }
}
