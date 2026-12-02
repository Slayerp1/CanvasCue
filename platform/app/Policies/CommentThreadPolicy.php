<?php

namespace App\Policies;

use App\Models\Canvas;
use App\Models\CommentThread;
use App\Models\User;

class CommentThreadPolicy
{
    public function view(User $user, CommentThread $commentThread): bool
    {
        $commentThread->loadMissing('canvas.project');

        return $user->can('view', $commentThread->canvas);
    }

    public function create(User $user, Canvas $canvas): bool
    {
        $canvas->loadMissing('project');

        return $canvas->archived_at === null
            && $canvas->project?->archived_at === null
            && $user->can('view', $canvas);
    }

    public function reply(User $user, CommentThread $commentThread): bool
    {
        $commentThread->loadMissing('canvas.project');

        return $commentThread->archived_at === null
            && $commentThread->canvas->archived_at === null
            && $commentThread->canvas->project?->archived_at === null
            && $user->can('view', $commentThread);
    }

    public function update(User $user, CommentThread $commentThread): bool
    {
        $commentThread->loadMissing('canvas.project');

        return $commentThread->archived_at === null
            && $commentThread->canvas->archived_at === null
            && $commentThread->canvas->project?->archived_at === null
            && (
                // Authors act on their own threads only while they can still see them.
                ($commentThread->created_by_user_id === $user->id && $user->can('view', $commentThread))
                || $user->can('update', $commentThread->canvas)
            );
    }

    /**
     * Changing a thread's status stays allowed on an archived canvas or project, so a team can still
     * tidy up feedback after archiving. Everything else (new comments, replies, edits) stays blocked.
     */
    public function changeStatus(User $user, CommentThread $commentThread): bool
    {
        $commentThread->loadMissing('canvas.project');

        return $commentThread->archived_at === null
            && $user->can('view', $commentThread->canvas)
            && (
                // Authors act on their own threads only while they can still see them.
                ($commentThread->created_by_user_id === $user->id && $user->can('view', $commentThread))
                || $user->can('update', $commentThread->canvas)
            );
    }
}
