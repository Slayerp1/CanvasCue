<?php

namespace App\Domain\Comments\Actions;

use App\Models\CommentThread;
use App\Models\User;
use InvalidArgumentException;

class UpdateCommentThreadTriage
{
    public const PRIORITY_LOW = 'low';

    public const PRIORITY_NORMAL = 'normal';

    public const PRIORITY_HIGH = 'high';

    public const PRIORITY_URGENT = 'urgent';

    public const PRIORITIES = [
        self::PRIORITY_LOW,
        self::PRIORITY_NORMAL,
        self::PRIORITY_HIGH,
        self::PRIORITY_URGENT,
    ];

    public function handle(CommentThread $thread, User $actor, ?User $assignee, string $priority): CommentThread
    {
        if (! in_array($priority, self::PRIORITIES, true)) {
            throw new InvalidArgumentException('Unsupported comment thread priority.');
        }

        $thread->loadMissing('workspace');

        if ($assignee !== null && ! $assignee->belongsToWorkspace($thread->workspace)) {
            throw new InvalidArgumentException('Assignee must belong to this workspace.');
        }

        $thread->forceFill([
            'assigned_to_user_id' => $assignee?->id,
            'priority' => $priority,
        ])->save();

        return $thread->refresh();
    }
}
