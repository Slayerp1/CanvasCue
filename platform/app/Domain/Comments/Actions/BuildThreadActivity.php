<?php

namespace App\Domain\Comments\Actions;

use App\Models\Activity;
use App\Models\Comment;
use App\Models\CommentThread;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Per-thread activity history for the thread view: who created it, replied, edited or deleted
 * comments, changed status, assignment or visibility, and when. Members only (it can reveal
 * team-only activity), oldest first.
 */
class BuildThreadActivity
{
    private const STATUS_LABELS = ['open' => 'Active', 'in_progress' => 'In Progress', 'in_review' => 'In Review', 'resolved' => 'Resolved'];

    public const LIMIT = 100;

    /**
     * @return list<array{id: string, actor: string, isYou: bool, text: string, createdAt: string|null}>
     */
    public function handle(CommentThread $thread, User $viewer): array
    {
        $commentIds = Comment::query()->where('comment_thread_id', $thread->id)->pluck('id');

        $activities = Activity::query()
            ->where('workspace_id', $thread->workspace_id)
            ->where(fn ($query) => $query
                ->where(fn ($q) => $q->where('subject_type', $thread->getMorphClass())->where('subject_id', $thread->id))
                ->orWhere(fn ($q) => $q->where('subject_type', (new Comment)->getMorphClass())->whereIn('subject_id', $commentIds)))
            ->with(['actor:id,name', 'guestActor:id,display_name'])
            ->orderBy('created_at')
            ->orderBy('id')
            ->limit(self::LIMIT)
            ->get();

        $assignees = $this->assigneeNames($activities);

        return $activities
            ->map(function (Activity $activity) use ($viewer, $assignees): ?array {
                $text = $this->describe($activity, $assignees);
                if ($text === null) {
                    return null;
                }

                return [
                    'id' => $activity->public_id,
                    'actor' => $activity->actor?->name ?? $activity->guestActor?->display_name ?? 'Someone',
                    'isYou' => $activity->actor_user_id !== null && $activity->actor_user_id === $viewer->id,
                    'text' => $text,
                    'createdAt' => $activity->created_at?->toISOString(),
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @param  Collection<string, string>  $assignees  public id => name
     */
    private function describe(Activity $activity, Collection $assignees): ?string
    {
        $p = $activity->properties ?? [];
        $status = fn (?string $value): string => self::STATUS_LABELS[$value] ?? (string) $value;

        return match ($activity->event_type) {
            'comment_thread.created' => 'created this comment',
            'comment.created' => 'replied',
            'comment.updated' => 'edited a comment',
            'comment.deleted' => 'deleted a reply',
            'comment_thread.status_updated' => 'moved this from '.$status($p['previous_status'] ?? null).' to '.$status($p['status'] ?? null),
            'comment_thread.visibility_updated' => ($p['visibility'] ?? null) === 'team' ? 'made this team-only' : 'made this visible to everyone',
            'comment_thread.archived' => 'deleted this comment',
            'comment_thread.triage_updated' => $this->describeTriage($p, $assignees),
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $p
     * @param  Collection<string, string>  $assignees
     */
    private function describeTriage(array $p, Collection $assignees): ?string
    {
        $before = $p['previous_assignee_public_id'] ?? null;
        $after = $p['assignee_public_id'] ?? null;
        if ($before !== $after) {
            return $after === null ? 'removed the assignee' : 'assigned this to '.($assignees[$after] ?? 'a teammate');
        }
        if (($p['previous_priority'] ?? null) !== ($p['priority'] ?? null)) {
            return 'changed the priority to '.($p['priority'] ?? 'normal');
        }

        return 'updated the labels';
    }

    /**
     * @param  Collection<int, Activity>  $activities
     * @return Collection<string, string>
     */
    private function assigneeNames(Collection $activities): Collection
    {
        $ids = $activities
            ->where('event_type', 'comment_thread.triage_updated')
            ->map(fn (Activity $activity) => $activity->properties['assignee_public_id'] ?? null)
            ->filter()
            ->unique()
            ->values();

        return $ids->isEmpty() ? collect() : User::query()->whereIn('public_id', $ids)->pluck('name', 'public_id');
    }
}
