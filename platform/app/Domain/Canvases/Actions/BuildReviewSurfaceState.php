<?php

namespace App\Domain\Canvases\Actions;

use App\Models\Canvas;
use App\Models\CommentThread;
use App\Models\RenderJob;

class BuildReviewSurfaceState
{
    public function handle(Canvas $canvas, ?RenderJob $latestRenderJob): array
    {
        $iframeState = $this->iframeState($canvas);
        $proxyState = $this->proxyState($canvas, $iframeState);
        $counts = $this->threadCounts($canvas);
        $threads = $this->threads($canvas);

        return [
            'mode' => 'browse',
            'viewport' => 'desktop',
            'target' => [
                'strategy' => 'direct_iframe_pending',
                'status' => $latestRenderJob?->status ?? 'not_checked',
                'message' => $latestRenderJob?->safe_message,
                'finalUrl' => $latestRenderJob?->result['final_url'] ?? null,
                'iframe' => $iframeState,
                'proxy' => $proxyState,
            ],
            'counts' => [
                'totalThreads' => $counts['totalThreads'],
                'active' => $counts['active'],
                'inProgress' => $counts['inProgress'],
                'inReview' => $counts['inReview'],
                'resolved' => $counts['resolved'],
            ],
            'threads' => $threads,
            'viewportPresets' => [
                ['id' => 'desktop', 'label' => 'Desktop', 'width' => 1440, 'height' => 900],
                ['id' => 'tablet', 'label' => 'Tablet', 'width' => 768, 'height' => 1024],
                ['id' => 'mobile', 'label' => 'Mobile', 'width' => 390, 'height' => 844],
            ],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function threads(Canvas $canvas): array
    {
        return $canvas->commentThreads()
            ->with([
                'creator:id,name',
                'firstComment',
                'firstComment.author:id,name',
                'comments' => fn ($query) => $query
                    ->oldest()
                    ->with('author:id,name'),
            ])
            ->latest()
            ->limit(20)
            ->get()
            ->map(function (CommentThread $thread): array {
                $firstComment = $thread->firstComment;

                return [
                    'id' => $thread->public_id,
                    'title' => $thread->title,
                    'status' => $thread->status,
                    'createdAt' => $thread->created_at?->toISOString(),
                    'creator' => [
                        'name' => $thread->creator?->name ?? 'Unknown user',
                    ],
                    'anchor' => [
                        'normalized' => [
                            'x' => (float) data_get($thread->anchor, 'normalized.x', 0),
                            'y' => (float) data_get($thread->anchor, 'normalized.y', 0),
                        ],
                        'viewport' => [
                            'width' => (int) data_get($thread->anchor, 'viewport.width', 0),
                            'height' => (int) data_get($thread->anchor, 'viewport.height', 0),
                        ],
                        'route' => [
                            'path' => data_get($thread->anchor, 'route.path'),
                            'title' => data_get($thread->anchor, 'route.title'),
                        ],
                        'scroll' => [
                            'x' => (int) data_get($thread->anchor, 'scroll.x', 0),
                            'y' => (int) data_get($thread->anchor, 'scroll.y', 0),
                        ],
                    ],
                    'firstComment' => $firstComment
                        ? [
                            'body' => $firstComment->body,
                            'authorName' => $firstComment->author?->name ?? 'Unknown user',
                            'createdAt' => $firstComment->created_at?->toISOString(),
                        ]
                        : null,
                    'comments' => $thread->comments
                        ->map(fn ($comment): array => [
                            'id' => $comment->public_id,
                            'body' => $comment->body,
                            'authorName' => $comment->author?->name ?? 'Unknown user',
                            'createdAt' => $comment->created_at?->toISOString(),
                            'kind' => data_get($comment->metadata, 'kind'),
                        ])
                        ->all(),
                ];
            })
            ->all();
    }

    /**
     * @return array{totalThreads: int, active: int, inProgress: int, inReview: int, resolved: int}
     */
    private function threadCounts(Canvas $canvas): array
    {
        $grouped = $canvas->commentThreads()
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $open = (int) ($grouped[CommentThread::STATUS_OPEN] ?? 0);
        $inProgress = (int) ($grouped[CommentThread::STATUS_IN_PROGRESS] ?? 0);
        $inReview = (int) ($grouped[CommentThread::STATUS_IN_REVIEW] ?? 0);
        $resolved = (int) ($grouped[CommentThread::STATUS_RESOLVED] ?? 0);

        return [
            'totalThreads' => $grouped->sum(),
            'active' => $open,
            'inProgress' => $inProgress,
            'inReview' => $inReview,
            'resolved' => $resolved,
        ];
    }

    private function iframeState(Canvas $canvas): array
    {
        $default = [
            'state' => 'not_enabled',
            'canAttempt' => false,
            'src' => null,
            'reason' => 'fixture_coverage_required',
            'safeMessage' => 'Direct iframe loading is disabled until deterministic fixture coverage verifies compatibility detection.',
            'sandbox' => $this->sandbox(),
        ];

        $stored = data_get($canvas->settings, 'review_surface.iframe');

        if (! is_array($stored)) {
            return $default;
        }

        $state = (string) ($stored['state'] ?? 'unknown');

        if (! in_array($state, ['candidate', 'blocked'], true)) {
            return $default;
        }

        return [
            'state' => $state,
            'canAttempt' => $state === 'candidate' && (bool) ($stored['canAttempt'] ?? false),
            'src' => $state === 'candidate' && (bool) ($stored['canAttempt'] ?? false)
                ? (string) ($stored['checkedUrl'] ?? $canvas->normalized_url)
                : null,
            'reason' => (string) ($stored['reason'] ?? 'unknown'),
            'safeMessage' => (string) ($stored['safeMessage'] ?? 'No iframe compatibility message was recorded.'),
            'sandbox' => $this->sandbox(),
        ];
    }

    private function sandbox(): array
    {
        return [
            'allow-same-origin',
            'allow-scripts',
            'allow-forms',
            'allow-popups',
        ];
    }

    private function proxyState(Canvas $canvas, array $iframeState): array
    {
        $stored = data_get($canvas->settings, 'review_surface.iframe');
        $iframeWasChecked = is_array($stored) && in_array((string) ($stored['state'] ?? ''), ['candidate', 'blocked'], true);
        $canAttempt = $iframeWasChecked && $iframeState['src'] === null;

        return [
            'state' => $canAttempt ? 'available' : 'not_available',
            'canAttempt' => $canAttempt,
            'src' => $canAttempt ? route('canvases.review.proxy', $canvas->public_id) : null,
            'reason' => $canAttempt ? 'direct_iframe_unavailable' : 'iframe_check_required',
            'safeMessage' => $canAttempt
                ? 'Direct iframe preview is unavailable. A controlled proxy preview can be attempted for this target.'
                : 'Run the iframe preview check before attempting controlled proxy preview.',
            'sandbox' => [
                'allow-scripts',
                'allow-forms',
                'allow-popups',
            ],
        ];
    }
}
