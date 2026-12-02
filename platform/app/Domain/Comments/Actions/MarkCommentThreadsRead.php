<?php

namespace App\Domain\Comments\Actions;

use App\Models\CommentThreadRead;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Records that a user has seen the current state of one or more threads.
 * Callers must have authorized the user for every thread id passed in.
 */
class MarkCommentThreadsRead
{
    /**
     * @param  list<int>  $threadIds
     */
    public function handle(User $user, array $threadIds): void
    {
        if ($threadIds === []) {
            return;
        }

        $now = Carbon::now();

        CommentThreadRead::query()->upsert(
            array_map(fn (int $threadId): array => [
                'user_id' => $user->id,
                'comment_thread_id' => $threadId,
                'last_read_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ], array_values(array_unique($threadIds))),
            ['user_id', 'comment_thread_id'],
            ['last_read_at', 'updated_at'],
        );
    }
}
