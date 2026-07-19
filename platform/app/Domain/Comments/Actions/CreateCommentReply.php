<?php

namespace App\Domain\Comments\Actions;

use App\Domain\Activity\Actions\RecordActivity;
use App\Domain\Canvases\Actions\BuildReviewSurfaceState;
use App\Domain\Notifications\Actions\NotifyCommentThreadParticipants;
use App\Events\CommentCreated;
use App\Models\Comment;
use App\Models\CommentThread;
use App\Models\User;
use InvalidArgumentException;

class CreateCommentReply
{
    public function __construct(
        private readonly RecordActivity $recordActivity,
        private readonly RecordCommentMentions $recordCommentMentions,
        private readonly NotifyCommentThreadParticipants $notifyCommentThreadParticipants,
    ) {}

    public function handle(CommentThread $thread, User $author, string $body): Comment
    {
        $thread->loadMissing('canvas');
        $body = trim($body);

        if ($body === '') {
            throw new InvalidArgumentException('Reply body is required.');
        }

        $comment = $thread->comments()->create([
            'workspace_id' => $thread->workspace_id,
            'author_user_id' => $author->id,
            'body' => $body,
            'metadata' => [
                'kind' => 'thread_reply',
            ],
        ]);

        $mentionedUsers = $this->recordCommentMentions->handle($comment, $author);

        $properties = [
            'thread_public_id' => $thread->public_id,
            'comment_public_id' => $comment->public_id,
        ];

        $this->recordActivity->handle($thread->workspace_id, $author, $comment, 'comment.created', $properties);
        $this->notifyCommentThreadParticipants->handle($thread, $author, 'comment.created', $properties, $mentionedUsers);

        $payload = app(BuildReviewSurfaceState::class)
            ->commentPayload($comment, null);

        CommentCreated::dispatch(
            $comment,
            $thread->public_id,
            $thread->canvas->public_id,
            $payload
        );

        return $comment;
    }
}
