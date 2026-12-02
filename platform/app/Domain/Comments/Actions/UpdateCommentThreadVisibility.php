<?php

namespace App\Domain\Comments\Actions;

use App\Domain\Activity\Actions\RecordActivity;
use App\Domain\Canvases\Actions\BuildReviewSurfaceState;
use App\Events\CommentThreadUpdated;
use App\Models\Comment;
use App\Models\CommentThread;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Makes a thread visible to everyone (guests included) or to the team only. The thread's first
 * comment follows; replies keep their own visibility, so a team-only reply never becomes public.
 */
class UpdateCommentThreadVisibility
{
    public function __construct(private readonly RecordActivity $recordActivity) {}

    public function handle(CommentThread $thread, User $actor, string $visibility): CommentThread
    {
        if (! in_array($visibility, [CommentThread::VISIBILITY_PUBLIC, CommentThread::VISIBILITY_TEAM], true)) {
            throw new InvalidArgumentException('Unsupported visibility.');
        }

        if ($thread->visibility === $visibility) {
            return $thread;
        }

        DB::transaction(function () use ($thread, $actor, $visibility): void {
            $previous = $thread->visibility;
            $thread->forceFill(['visibility' => $visibility])->save();

            $first = $thread->comments()->oldest('id')->first();
            $first?->forceFill(['visibility' => $visibility === CommentThread::VISIBILITY_TEAM ? Comment::VISIBILITY_TEAM : Comment::VISIBILITY_PUBLIC])->save();

            $this->recordActivity->handle($thread->workspace_id, $actor, $thread, 'comment_thread.visibility_updated', [
                'thread_public_id' => $thread->public_id,
                'previous_visibility' => $previous,
                'visibility' => $visibility,
            ]);
        });

        $thread->loadMissing('canvas');
        CommentThreadUpdated::dispatch($thread, app(BuildReviewSurfaceState::class)->threadPayload($thread, null));

        return $thread->refresh();
    }
}
