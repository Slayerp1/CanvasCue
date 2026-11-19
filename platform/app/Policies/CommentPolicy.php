<?php

namespace App\Policies;

use App\Models\Comment;
use App\Models\User;

class CommentPolicy
{
    public function update(User $user, Comment $comment): bool
    {
        $comment->loadMissing('thread.canvas.project');

        return $comment->deleted_at === null
            && $comment->thread->archived_at === null
            && $comment->thread->canvas->archived_at === null
            && $comment->thread->canvas->project?->archived_at === null
            && (
                $comment->author_user_id === $user->id
                || $user->can('update', $comment->thread->canvas)
            );
    }

    public function delete(User $user, Comment $comment): bool
    {
        return $this->update($user, $comment);
    }
}
