<?php

namespace App\Domain\Comments\Actions;

use App\Models\Comment;
use App\Models\User;

class DeleteComment
{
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

        return $comment->refresh();
    }
}
