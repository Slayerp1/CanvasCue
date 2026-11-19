<?php

namespace App\Domain\Comments\Actions;

use App\Domain\Activity\Actions\RecordActivity;
use App\Events\CommentThreadUpdated;
use App\Models\CommentThread;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * "Delete" from bulk actions: archives the thread. It disappears from the review page, counts,
 * exports and search, but the rows stay for audit history.
 */
class ArchiveCommentThread
{
    public function __construct(private readonly RecordActivity $recordActivity) {}

    public function handle(CommentThread $thread, User $actor): void
    {
        DB::transaction(function () use ($thread, $actor): void {
            $thread->forceFill(['archived_at' => now()])->save();
            $this->recordActivity->handle($thread->workspace_id, $actor, $thread, 'comment_thread.archived', [
                'thread_public_id' => $thread->public_id,
            ]);
        });

        // IDs only; clients re-fetch, get 404 and drop the thread.
        $thread->loadMissing('canvas');
        CommentThreadUpdated::dispatch($thread, []);
    }
}
