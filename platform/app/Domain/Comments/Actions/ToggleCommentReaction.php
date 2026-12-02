<?php

namespace App\Domain\Comments\Actions;

use App\Events\CommentUpdated;
use App\Models\Comment;
use App\Models\CommentReaction;
use App\Models\GuestIdentity;
use App\Models\User;
use Illuminate\Broadcasting\BroadcastException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Adds the actor's reaction, or removes it if already present. Callers authorize the actor for the comment.
 */
class ToggleCommentReaction
{
    public function handle(Comment $comment, User|GuestIdentity $actor, string $emoji): bool
    {
        if (! in_array($emoji, CommentReaction::ALLOWED, true)) {
            throw new InvalidArgumentException('Unsupported reaction.');
        }

        $owner = $actor instanceof User ? ['user_id' => $actor->id] : ['guest_identity_id' => $actor->id];

        $added = DB::transaction(function () use ($comment, $owner, $emoji): bool {
            $existing = CommentReaction::query()
                ->where('comment_id', $comment->id)
                ->where($owner)
                ->where('emoji', $emoji)
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                $existing->delete();

                return false;
            }

            CommentReaction::query()->create(['comment_id' => $comment->id, 'emoji' => $emoji] + $owner);

            return true;
        });

        // IDs-only broadcast so other viewers refresh the thread.
        try {
            $comment->loadMissing('thread.canvas');
            CommentUpdated::dispatch($comment, []);
        } catch (BroadcastException $exception) {
            report($exception);
        }

        return $added;
    }
}
