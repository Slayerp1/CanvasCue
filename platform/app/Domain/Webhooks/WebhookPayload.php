<?php

namespace App\Domain\Webhooks;

use App\Models\Activity;
use App\Models\Canvas;
use App\Models\CanvasReviewDecision;
use App\Models\Comment;
use App\Models\CommentThread;

/**
 * Builds the JSON body for a webhook event from the activity that triggered it.
 * Returns null when there is nothing to send (deleted subject, or team-only content the
 * webhook did not opt into).
 */
class WebhookPayload
{
    private const STATUS_LABELS = ['open' => 'Active', 'in_progress' => 'In Progress', 'in_review' => 'In Review', 'resolved' => 'Resolved'];

    /**
     * @return array<string, mixed>|null
     */
    public function forActivity(Activity $activity, string $event, bool $includeTeamOnly): ?array
    {
        $activity->loadMissing(['actor:id,name', 'guestActor:id,display_name', 'subject']);
        $subject = $activity->subject;

        $data = match (true) {
            $subject instanceof CommentThread => $this->thread($subject, $activity),
            $subject instanceof Comment => $this->reply($subject),
            $subject instanceof CanvasReviewDecision => $this->decision($subject),
            $subject instanceof Canvas => ['canvas' => $this->canvas($subject)],
            default => null,
        };
        if ($data === null) {
            return null;
        }
        if (! $includeTeamOnly && (($data['comment']['visibility'] ?? 'public') === 'team')) {
            return null;
        }

        return [
            'event' => $event,
            'createdAt' => $activity->created_at?->toISOString(),
            'actor' => ['name' => $activity->actor?->name ?? $activity->guestActor?->display_name, 'guest' => $activity->guest_identity_id !== null],
            ...$data,
        ];
    }

    /**
     * "Send to webhook" from the review sidebar: the selected comments with their replies.
     * Team-only comments and replies are left out unless the webhook opted into them.
     *
     * @param  list<int>  $threadIds
     * @return array<string, mixed>|null
     */
    public function forThreads(Canvas $canvas, array $threadIds, ?string $actorName, bool $includeTeamOnly): ?array
    {
        $threads = CommentThread::query()
            ->where('canvas_id', $canvas->id)
            ->whereIn('id', $threadIds)
            ->when(! $includeTeamOnly, fn ($query) => $query->where('visibility', '!=', 'team'))
            ->with([
                'canvas',
                'comments' => fn ($query) => $query->whereNull('deleted_at')->oldest('id'),
                'comments.author:id,name',
                'comments.guestIdentity:id,display_name',
            ])
            ->oldest('id')
            ->get();
        if ($threads->isEmpty()) {
            return null;
        }

        return [
            'event' => 'comments.exported',
            'createdAt' => now()->toISOString(),
            'actor' => ['name' => $actorName, 'guest' => false],
            'canvas' => $this->canvas($canvas),
            'comments' => $threads->map(function (CommentThread $thread) use ($includeTeamOnly): array {
                $comments = $thread->comments
                    ->filter(fn (Comment $comment): bool => $includeTeamOnly || $comment->visibility !== 'team')
                    ->values();
                $first = $comments->first();

                return [
                    ...$this->commentFields($thread),
                    'body' => $first?->body,
                    'author' => $this->authorName($first),
                    'createdAt' => $thread->created_at?->toISOString(),
                    'replies' => $comments->slice(1)->map(fn (Comment $reply): array => [
                        'id' => $reply->public_id,
                        'body' => $reply->body,
                        'author' => $this->authorName($reply),
                        'createdAt' => $reply->created_at?->toISOString(),
                    ])->values()->all(),
                ];
            })->all(),
        ];
    }

    private function authorName(?Comment $comment): ?string
    {
        return $comment?->author?->name ?? $comment?->guestIdentity?->display_name;
    }

    /** @return array<string, mixed> */
    public function sample(): array
    {
        return [
            'event' => 'webhook.test',
            'createdAt' => now()->toISOString(),
            'actor' => ['name' => 'CanvasCue', 'guest' => false],
            'message' => 'This is a test delivery from CanvasCue. Your endpoint is set up correctly.',
        ];
    }

    /** @return array<string, mixed>|null */
    private function thread(CommentThread $thread, Activity $activity): ?array
    {
        $thread->loadMissing(['canvas', 'comments' => fn ($query) => $query->oldest('id')->limit(1)]);
        if ($thread->canvas === null) {
            return null;
        }
        $properties = $activity->properties ?? [];

        return [
            'canvas' => $this->canvas($thread->canvas),
            'comment' => [
                ...$this->commentFields($thread),
                'body' => $thread->comments->first()?->body,
                'previousStatus' => isset($properties['previous_status']) ? (self::STATUS_LABELS[$properties['previous_status']] ?? $properties['previous_status']) : null,
            ],
        ];
    }

    /** @return array<string, mixed>|null */
    private function reply(Comment $comment): ?array
    {
        $comment->loadMissing('thread.canvas');
        $thread = $comment->thread;
        if ($thread === null || $thread->canvas === null || $comment->deleted_at !== null) {
            return null;
        }

        return [
            'canvas' => $this->canvas($thread->canvas),
            'comment' => [...$this->commentFields($thread), 'visibility' => $comment->visibility === 'team' || $thread->visibility === 'team' ? 'team' : 'public'],
            'reply' => ['id' => $comment->public_id, 'body' => $comment->body],
        ];
    }

    /** @return array<string, mixed>|null */
    private function decision(CanvasReviewDecision $decision): ?array
    {
        $decision->loadMissing(['canvas', 'canvasVersion']);
        if ($decision->canvas === null) {
            return null;
        }

        return [
            'canvas' => $this->canvas($decision->canvas),
            'review' => ['outcome' => $decision->outcome->value, 'versionNumber' => $decision->canvasVersion?->version_number, 'note' => $decision->note],
        ];
    }

    /** @return array<string, mixed> */
    private function commentFields(CommentThread $thread): array
    {
        $path = (string) (data_get($thread->anchor, 'route.path') ?: '/');

        return [
            'id' => $thread->public_id,
            'status' => self::STATUS_LABELS[$thread->status] ?? $thread->status,
            'visibility' => $thread->visibility,
            'page' => $path,
            'element' => data_get($thread->anchor, 'element.selector'),
            'url' => route('canvases.review', ['canvas' => $thread->canvas->public_id, 'thread' => $thread->public_id]),
        ];
    }

    /** @return array<string, mixed> */
    private function canvas(Canvas $canvas): array
    {
        return [
            'id' => $canvas->public_id,
            'title' => $canvas->title,
            'type' => $canvas->type,
            'website' => $canvas->type === Canvas::TYPE_WEBSITE ? $canvas->normalized_url : null,
            'url' => route('canvases.review', $canvas->public_id),
        ];
    }
}
