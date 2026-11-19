<?php

namespace App\Domain\Comments\Actions;

use App\Domain\Canvases\Services\UnsafeWebsiteUrlException;
use App\Domain\Canvases\Services\WebsiteUrlSafety;
use App\Models\Canvas;
use App\Models\CommentThread;
use App\Models\RenderJob;

/**
 * Queues a renderer job that captures the page around a new comment's pin for "Comment left on".
 * The URL is the canvas origin plus the comment's page path, and must pass the SSRF safety check.
 */
class QueueCommentScreenshot
{
    public function __construct(private readonly WebsiteUrlSafety $urlSafety) {}

    public function handle(CommentThread $thread): ?RenderJob
    {
        // Without a configured renderer nobody would process the job.
        if (blank(config('services.renderer.token'))) {
            return null;
        }

        $thread->loadMissing('canvas');
        $canvas = $thread->canvas;
        $origin = $this->origin((string) $canvas?->normalized_url);
        $document = data_get($thread->anchor, 'document');

        if ($canvas === null || $canvas->type !== Canvas::TYPE_WEBSITE || $origin === null || ! is_array($document)) {
            return null;
        }

        $path = (string) (data_get($thread->anchor, 'route.path') ?: '/');
        $url = $origin.(str_starts_with($path, '/') ? $path : '/'.$path);

        try {
            $safe = $this->urlSafety->validate($url);
        } catch (UnsafeWebsiteUrlException) {
            return null; // e.g. local fixtures or private hosts: no screenshot
        }

        return RenderJob::query()->create([
            'workspace_id' => $canvas->workspace_id,
            'canvas_id' => $canvas->id,
            'comment_thread_id' => $thread->id,
            'type' => RenderJob::TYPE_COMMENT_SCREENSHOT,
            'status' => RenderJob::STATUS_QUEUED,
            'target_url' => $safe->normalized,
            'payload' => [
                'job_schema_version' => 1,
                'type' => RenderJob::TYPE_COMMENT_SCREENSHOT,
                'width' => max(320, min(2560, (int) data_get($thread->anchor, 'viewport.width', 1280))),
                'height' => max(320, min(2000, (int) data_get($thread->anchor, 'viewport.height', 800))),
                'point' => ['x' => max(0, (int) $document['x']), 'y' => max(0, (int) $document['y'])],
                'selector' => data_get($thread->anchor, 'element.selector'),
            ],
            'retryable' => true,
            'attempts' => 0,
            'available_at' => now(),
        ]);
    }

    private function origin(string $url): ?string
    {
        $parts = parse_url($url);

        return isset($parts['scheme'], $parts['host'])
            ? $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '')
            : null;
    }
}
