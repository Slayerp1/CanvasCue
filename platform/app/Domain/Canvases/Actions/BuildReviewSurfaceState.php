<?php

namespace App\Domain\Canvases\Actions;

use App\Models\Canvas;
use App\Models\CanvasVersion;
use App\Models\Comment;
use App\Models\CommentThread;
use App\Models\RenderJob;
use App\Models\User;
use App\Models\WorkspaceLabel;
use App\Models\WorkspaceMember;
use Illuminate\Support\Str;

class BuildReviewSurfaceState
{
    public function handle(
        Canvas $canvas,
        ?RenderJob $latestRenderJob,
        string $threadFilter = 'all',
        ?string $highlightedThreadId = null,
        string $threadSort = 'latest',
        ?User $viewer = null,
        ?CanvasVersion $version = null,
        string $threadLabelFilter = '',
    ): array {
        $threadFilter = in_array($threadFilter, [...CommentThread::STATUSES, 'all'], true) ? $threadFilter : 'all';
        $threadSort = in_array($threadSort, ['latest', 'oldest', 'priority'], true) ? $threadSort : 'latest';
        $highlightedThreadId = $this->highlightedThreadId($canvas, $version, $highlightedThreadId);
        $iframeState = $this->iframeState($canvas);
        $proxyState = $this->proxyState($canvas, $iframeState);
        $counts = $this->threadCounts($canvas, $version);
        $threads = $this->threads($canvas, $version, $threadFilter, $threadSort, $viewer, $threadLabelFilter);
        $availableLabels = $this->availableLabels($canvas);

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
            'threadFilter' => $threadFilter,
            'threadSort' => $threadSort,
            'threadLabelFilter' => $threadLabelFilter,
            'highlightedThreadId' => $highlightedThreadId,
            'threads' => $threads,
            'availableLabels' => $availableLabels,
            'assignees' => $this->assignees($canvas),
            'availableLabels' => WorkspaceLabel::query()
                ->where('workspace_id', $canvas->workspace_id)
                ->orderBy('name')
                ->get(['public_id', 'name', 'color'])
                ->map(fn (WorkspaceLabel $label): array => [
                    'id' => $label->public_id,
                    'name' => $label->name,
                    'color' => $label->color,
                ])->all(),
            'mentionSuggestions' => $this->mentionSuggestions($canvas),
            'viewportPresets' => [
                ['id' => 'desktop', 'label' => 'Desktop', 'width' => 1440, 'height' => 900],
                ['id' => 'tablet', 'label' => 'Tablet', 'width' => 768, 'height' => 1024],
                ['id' => 'mobile', 'label' => 'Mobile', 'width' => 390, 'height' => 844],
            ],
        ];
    }

    private function highlightedThreadId(Canvas $canvas, ?CanvasVersion $version, ?string $highlightedThreadId): ?string
    {
        if ($highlightedThreadId === null || $highlightedThreadId === '') {
            return null;
        }

        $query = $canvas->commentThreads()->where('public_id', $highlightedThreadId);
        if ($version) {
            $query->where('canvas_version_id', $version->id);
        }

        return $query->exists() ? $highlightedThreadId : null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function threads(Canvas $canvas, ?CanvasVersion $version, string $threadFilter, string $threadSort, ?User $viewer, string $threadLabelFilter = ''): array
    {
        return $canvas->commentThreads()
            ->when($version, fn ($query) => $query->where('canvas_version_id', $version->id))
            ->when($threadFilter !== 'all', fn ($query) => $query->where('status', $threadFilter))
            ->when($threadLabelFilter !== '', fn ($query) => $query->whereJsonContains('labels', $threadLabelFilter))
            ->when(
                $threadSort === 'priority',
                fn ($query) => $query
                    ->orderByRaw("CASE priority WHEN 'urgent' THEN 0 WHEN 'high' THEN 1 WHEN 'normal' THEN 2 WHEN 'low' THEN 3 ELSE 4 END")
                    ->latest(),
                fn ($query) => $threadSort === 'oldest' ? $query->oldest() : $query->latest(),
            )
            ->with([
                'creator:id,name',
                'assignee:id,public_id,name',
                'firstComment',
                'firstComment.author:id,name',
                'comments' => fn ($query) => $query
                    ->oldest()
                    ->with('author:id,name'),
            ])
            ->limit(20)
            ->get()
            ->map(function (CommentThread $thread) use ($viewer): array {
                return $this->threadPayload($thread, $viewer);
            })
            ->all();
    }

    /**
     * @return array<int, string>
     */
    private function availableLabels(Canvas $canvas): array
    {
        $tenantLabels = $canvas->workspace
            ->commentThreads()
            ->whereNotNull('labels')
            ->pluck('labels')
            ->flatten()
            ->filter()
            ->map(fn ($label) => (string) $label)
            ->unique()
            ->values()
            ->all();

        return array_values(array_unique(array_merge(['bug', 'design', 'copy', 'ux'], $tenantLabels)));
    }

    public function threadPayload(CommentThread $thread, ?User $viewer): array
    {
        $firstComment = $thread->firstComment;

        return [
            'id' => $thread->public_id,
            'title' => $thread->title,
            'status' => $thread->status,
            'priority' => $thread->priority ?? 'normal',
            'labels' => array_values(array_filter($thread->labels ?? [], static fn ($label): bool => is_string($label) && $label !== '')),
            'createdAt' => $thread->created_at?->toISOString(),
            'creator' => [
                'name' => $thread->creator?->name ?? 'Unknown user',
            ],
            'assignee' => $thread->assignee
                ? [
                    'id' => $thread->assignee->public_id,
                    'name' => $thread->assignee->name,
                ]
                : null,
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
                    'body' => $firstComment->deleted_at !== null ? 'This comment was deleted.' : $firstComment->body,
                    'authorName' => $firstComment->author?->name ?? 'Unknown user',
                    'createdAt' => $firstComment->created_at?->toISOString(),
                    'isDeleted' => $firstComment->deleted_at !== null,
                ]
                : null,
            'comments' => $thread->comments
                ->map(fn (Comment $comment): array => $this->commentPayload($comment, $viewer))
                ->all(),
        ];
    }

    public function commentPayload(Comment $comment, ?User $viewer): array
    {
        $deleted = $comment->deleted_at !== null;

        return [
            'id' => $comment->public_id,
            'body' => $deleted ? 'This comment was deleted.' : $comment->body,
            'authorName' => $comment->author?->name ?? 'Unknown user',
            'createdAt' => $comment->created_at?->toISOString(),
            'editedAt' => $comment->edited_at?->toISOString(),
            'deletedAt' => $comment->deleted_at?->toISOString(),
            'isDeleted' => $deleted,
            'kind' => data_get($comment->metadata, 'kind'),
            'canUpdate' => $viewer !== null && $viewer->can('update', $comment),
            'canDelete' => $viewer !== null && $viewer->can('delete', $comment),
        ];
    }

    /**
     * @return array<int, array{id: string, name: string, role: string}>
     */
    private function assignees(Canvas $canvas): array
    {
        return $canvas->workspace
            ->members()
            ->with('user:id,public_id,name')
            ->whereIn('role', [
                WorkspaceMember::ROLE_OWNER,
                WorkspaceMember::ROLE_ADMIN,
                WorkspaceMember::ROLE_MEMBER,
            ])
            ->orderBy('role')
            ->get()
            ->filter(fn (WorkspaceMember $member): bool => $member->user !== null)
            ->map(fn (WorkspaceMember $member): array => [
                'id' => $member->user->public_id,
                'name' => $member->user->name,
                'role' => $member->role,
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<int, array{id: string, name: string, role: string, token: string}>
     */
    private function mentionSuggestions(Canvas $canvas): array
    {
        return $canvas->workspace
            ->members()
            ->with('user:id,public_id,name,email')
            ->whereIn('role', [
                WorkspaceMember::ROLE_OWNER,
                WorkspaceMember::ROLE_ADMIN,
                WorkspaceMember::ROLE_MEMBER,
            ])
            ->orderBy('role')
            ->get()
            ->filter(fn (WorkspaceMember $member): bool => $member->user !== null)
            ->map(fn (WorkspaceMember $member): array => [
                'id' => $member->user->public_id,
                'name' => $member->user->name,
                'role' => $member->role,
                'token' => $this->mentionToken($member->user),
            ])
            ->values()
            ->all();
    }

    private function mentionToken(User $user): string
    {
        $emailAlias = Str::of(Str::before($user->email, '@'))
            ->lower()
            ->replaceMatches('/[^a-z0-9._-]/', '')
            ->toString();

        if ($emailAlias !== '') {
            return $emailAlias;
        }

        return Str::slug($user->name);
    }

    /**
     * @return array{totalThreads: int, active: int, inProgress: int, inReview: int, resolved: int}
     */
    private function threadCounts(Canvas $canvas, ?CanvasVersion $version): array
    {
        $grouped = $canvas->commentThreads()
            ->when($version, fn ($query) => $query->where('canvas_version_id', $version->id))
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
