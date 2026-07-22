<?php

namespace App\Domain\Comments\Actions;

use App\Domain\Activity\Actions\RecordActivity;
use App\Domain\Canvases\Actions\BuildReviewSurfaceState;
use App\Domain\Notifications\Actions\NotifyCommentThreadParticipants;
use App\Events\CommentThreadTriageUpdated;
use App\Models\CommentThread;
use App\Models\User;
use App\Models\WorkspaceLabel;
use InvalidArgumentException;

class UpdateCommentThreadTriage
{
    public function __construct(
        private readonly RecordActivity $recordActivity,
        private readonly NotifyCommentThreadParticipants $notifyCommentThreadParticipants,
    ) {}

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

    public function handle(CommentThread $thread, User $actor, ?User $assignee, string $priority, array $labels = []): CommentThread
    {
        if (! in_array($priority, self::PRIORITIES, true)) {
            throw new InvalidArgumentException('Unsupported comment thread priority.');
        }

        $thread->loadMissing('workspace');

        if ($assignee !== null && ! $assignee->belongsToWorkspace($thread->workspace)) {
            throw new InvalidArgumentException('Assignee must belong to this workspace.');
        }

        $previousAssigneePublicId = $thread->assignee?->public_id;
        $previousPriority = $thread->priority;

        $normalizedLabels = array_values(array_unique(array_filter(array_map(static fn (string $label): string => trim($label), $labels))));
        foreach ($normalizedLabels as $label) {
            WorkspaceLabel::query()->firstOrCreate([
                'workspace_id' => $thread->workspace_id,
                'name' => $label,
            ]);
        }

        $thread->forceFill([
            'assigned_to_user_id' => $assignee?->id,
            'priority' => $priority,
            'labels' => $normalizedLabels,
        ])->save();

        $properties = [
            'thread_public_id' => $thread->public_id,
            'previous_assignee_public_id' => $previousAssigneePublicId,
            'assignee_public_id' => $assignee?->public_id,
            'previous_priority' => $previousPriority,
            'priority' => $priority,
        ];

        $this->recordActivity->handle($thread->workspace_id, $actor, $thread, 'comment_thread.triage_updated', $properties);
        $this->notifyCommentThreadParticipants->handle($thread, $actor, 'comment_thread.triage_updated', $properties);

        $thread->loadMissing(['canvas', 'comments']);
        $payload = app(BuildReviewSurfaceState::class)
            ->threadPayload($thread, null);

        CommentThreadTriageUpdated::dispatch(
            $thread,
            $thread->canvas->public_id,
            $payload
        );

        return $thread->refresh();
    }
}
