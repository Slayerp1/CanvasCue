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

    /** Swatches offered when creating a label (soft pastels; the label text stays dark for contrast). */
    public const LABEL_COLORS = [
        '#fecaca', '#fed7aa', '#fef08a', '#d9f99d', '#a7f3d0', '#a5f3fc',
        '#bae6fd', '#c7d2fe', '#ddd6fe', '#f5d0fe', '#fbcfe8', '#e7e5e4',
    ];

    /**
     * @param  list<string>  $labels
     * @param  array<string, string>  $labelColors  colour for labels created by this change, keyed by label name
     */
    public function handle(CommentThread $thread, User $actor, ?User $assignee, string $priority, array $labels = [], array $labelColors = []): CommentThread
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
            $color = $labelColors[$label] ?? null;
            WorkspaceLabel::query()->firstOrCreate([
                'workspace_id' => $thread->workspace_id,
                'name' => $label,
            ], [
                'color' => in_array($color, self::LABEL_COLORS, true) ? $color : null,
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

        CommentThreadTriageUpdated::dispatch($thread, $payload);

        return $thread->refresh();
    }
}
