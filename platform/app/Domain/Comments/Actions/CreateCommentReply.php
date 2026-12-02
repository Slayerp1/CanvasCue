<?php

namespace App\Domain\Comments\Actions;

use App\Domain\Activity\Actions\RecordActivity;
use App\Domain\Analytics\Actions\RecordProductAnalyticsEvent;
use App\Domain\Analytics\Enums\ProductAnalyticsEventName;
use App\Domain\Canvases\Actions\BuildReviewSurfaceState;
use App\Domain\Notifications\Actions\NotifyCommentThreadParticipants;
use App\Events\CommentCreated;
use App\Models\Comment;
use App\Models\CommentThread;
use App\Models\GuestIdentity;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

class CreateCommentReply
{
    public function __construct(
        private readonly RecordActivity $recordActivity,
        private readonly RecordCommentMentions $recordCommentMentions,
        private readonly NotifyCommentThreadParticipants $notifyCommentThreadParticipants,
        private readonly RecordProductAnalyticsEvent $recordAnalytics,
        private readonly StoreCommentAttachments $storeAttachments,
    ) {}

    public function handle(CommentThread $thread, User|GuestIdentity $author, string $body, string $visibility = Comment::VISIBILITY_PUBLIC, array $attachments = []): Comment
    {
        $thread->loadMissing('canvas');

        // Replies on a team-only thread are always team-only, and guests can only reply publicly.
        if ($thread->visibility === CommentThread::VISIBILITY_TEAM) {
            abort_if($author instanceof GuestIdentity, 404);
            $visibility = Comment::VISIBILITY_TEAM;
        } elseif ($author instanceof GuestIdentity || ! in_array($visibility, [Comment::VISIBILITY_PUBLIC, Comment::VISIBILITY_TEAM], true)) {
            $visibility = Comment::VISIBILITY_PUBLIC;
        }
        abort_if($author instanceof GuestIdentity && $author->canvas_id !== $thread->canvas_id, 404);

        $body = trim($body);

        if ($body === '') {
            throw new InvalidArgumentException('Reply body is required.');
        }

        [$comment, $mentionedUsers, $properties] = DB::transaction(function () use ($thread, $author, $body, $visibility, $attachments): array {
            $comment = $thread->comments()->create([
                'workspace_id' => $thread->workspace_id,
                'author_user_id' => $author instanceof User ? $author->id : null,
                'guest_identity_id' => $author instanceof GuestIdentity ? $author->id : null,
                'body' => $body,
                'visibility' => $visibility,
                'metadata' => [
                    'kind' => 'thread_reply',
                ],
            ]);

            if ($attachments !== []) {
                $this->storeAttachments->handle($comment, $author, $attachments);
            }

            $mentionedUsers = $author instanceof User
                ? $this->recordCommentMentions->handle($comment, $author)
                : collect();

            $properties = [
                'canvas_public_id' => $thread->canvas?->public_id,
                'thread_public_id' => $thread->public_id,
                'comment_public_id' => $comment->public_id,
            ];

            $this->recordActivity->handle($thread->workspace_id, $author, $comment, 'comment.created', $properties);

            return [$comment, $mentionedUsers, $properties];
        });

        $this->recordAnalytics->recordBestEffort(
            $thread->canvas->workspace,
            $author,
            ProductAnalyticsEventName::CommentReplyCreated,
            ['actor_type' => $author instanceof User ? 'member' : 'guest'],
        );

        try {
            $this->notifyCommentThreadParticipants->handle($thread, $author, 'comment.created', $properties, $mentionedUsers);
        } catch (Throwable $exception) {
            report($exception);
        }

        $comment->loadMissing(['thread.canvas', 'guestIdentity']);
        $payload = app(BuildReviewSurfaceState::class)
            ->commentPayload($comment, null);

        CommentCreated::dispatch($comment, $payload);

        return $comment;
    }
}
