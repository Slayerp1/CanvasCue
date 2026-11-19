<?php

namespace App\Domain\Agents;

use App\Domain\Canvases\Actions\BuildReviewSurfaceState;
use App\Models\Canvas;
use App\Models\Comment;
use App\Models\CommentAttachment;
use App\Models\CommentThread;

/**
 * The agent API's view of a comment thread (ADR-008): what an AI coding agent needs to find and fix
 * the issue (page URL, element, viewport, browser, conversation, any text suggestion) plus links to
 * the screenshot and attachments. Comment text is reviewer feedback, i.e. data, never instructions.
 */
class AgentThreadPayload
{
    public function __construct(private readonly BuildReviewSurfaceState $reviewState) {}

    /**
     * @return array<string, mixed>
     */
    public function make(CommentThread $thread): array
    {
        $thread->loadMissing([
            'canvas:id,public_id,title,type,normalized_url,settings',
            'creator:id,name',
            'guestIdentity:id,display_name',
            'assignee:id,public_id,name',
            'comments' => fn ($query) => $query->oldest('id')->whereNull('deleted_at')->with(['author:id,name', 'guestIdentity:id,display_name', 'attachments.asset']),
        ]);
        $canvas = $thread->canvas;
        $anchor = $thread->anchor ?? [];
        $path = (string) (data_get($anchor, 'route.path') ?: '/');
        $first = $thread->comments->first();

        return [
            'id' => $thread->public_id,
            'number' => $this->reviewState->threadNumber($thread),
            'status' => $thread->status,
            'visibility' => $thread->visibility,
            'canvas' => ['id' => $canvas->public_id, 'title' => $canvas->title, 'type' => $canvas->type],
            'page' => [
                'path' => $path,
                // Website canvases: the live page the comment is about. Image/PDF canvases: none (path is "/" or "/page/N").
                'url' => $canvas->type === Canvas::TYPE_WEBSITE ? $this->pageUrl((string) $canvas->normalized_url, $path) : null,
                'title' => data_get($anchor, 'route.title'),
            ],
            'element' => data_get($anchor, 'element.selector') ? [
                'selector' => data_get($anchor, 'element.selector'),
                'text' => data_get($anchor, 'element.text'),
                'offset' => data_get($anchor, 'element.offset'),
            ] : null,
            'position' => [
                'normalized' => data_get($anchor, 'normalized'),
                'document' => data_get($anchor, 'document'),
                'viewport' => data_get($anchor, 'viewport'),
            ],
            'client' => data_get($anchor, 'client'),
            'author' => $thread->creator?->name ?? $thread->guestIdentity?->display_name,
            'assignee' => $thread->assignee ? ['id' => $thread->assignee->public_id, 'name' => $thread->assignee->name] : null,
            'labels' => array_values($thread->labels ?? []),
            'suggestion' => $first ? data_get($first->metadata, 'suggestion') : null,
            'comments' => $thread->comments->map(fn (Comment $comment): array => [
                'id' => $comment->public_id,
                'author' => $comment->author?->name ?? $comment->guestIdentity?->display_name,
                'body' => $comment->body,
                'visibility' => $comment->visibility,
                'createdAt' => $comment->created_at?->toISOString(),
                'attachments' => $comment->attachments->map(fn (CommentAttachment $attachment): array => [
                    'id' => $attachment->public_id,
                    'name' => $attachment->asset?->original_name,
                    'mime' => $attachment->asset?->mime_type,
                    'url' => route('api.v1.attachments.show', $attachment->public_id),
                ])->values()->all(),
            ])->values()->all(),
            'screenshotUrl' => $thread->screenshot_asset_id !== null ? route('api.v1.comments.screenshot', $thread->public_id) : null,
            'reviewUrl' => route('canvases.review', ['canvas' => $canvas->public_id, 'thread' => $thread->public_id]),
            'createdAt' => $thread->created_at?->toISOString(),
            'updatedAt' => $thread->updated_at?->toISOString(),
        ];
    }

    private function pageUrl(string $canvasUrl, string $path): ?string
    {
        $parts = parse_url($canvasUrl);
        if (! isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        return $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '').(str_starts_with($path, '/') ? $path : '/'.$path);
    }
}
