<?php

namespace App\Domain\Canvases\Actions;

use App\Domain\Canvases\Enums\ReviewAudience;
use App\Domain\Canvases\Services\ReviewProxyOrigin;
use App\Models\Canvas;
use App\Models\CanvasReviewDecision;
use App\Models\CanvasVersion;
use App\Models\Comment;
use App\Models\CommentAttachment;
use App\Models\CommentReaction;
use App\Models\CommentThread;
use App\Models\CommentThreadRead;
use App\Models\GuestIdentity;
use App\Models\RenderJob;
use App\Models\User;
use App\Models\WorkspaceLabel;
use App\Models\WorkspaceMember;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class BuildReviewSurfaceState
{
    public function handle(
        Canvas $canvas,
        ?RenderJob $latestRenderJob,
        string $threadFilter = 'all',
        ?string $highlightedThreadId = null,
        string $threadSort = 'latest',
        User|GuestIdentity|null $viewer = null,
        ?CanvasVersion $version = null,
        string $threadLabelFilter = '',
        ReviewAudience $audience = ReviewAudience::Team,
    ): array {
        $threadFilter = in_array($threadFilter, [...CommentThread::STATUSES, 'all'], true) ? $threadFilter : 'all';
        $threadSort = in_array($threadSort, ['latest', 'oldest', 'priority'], true) ? $threadSort : 'latest';
        $highlightedThreadId = $this->highlightedThreadId($canvas, $version, $highlightedThreadId, $audience);
        $iframeState = $this->iframeState($canvas);
        $proxyState = $this->proxyState($canvas, $iframeState, $audience);
        $counts = $this->threadCounts($canvas, $version, $audience);
        $threads = $this->threads($canvas, $version, $threadFilter, $threadSort, $viewer, $threadLabelFilter, $audience);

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
            'assignees' => $audience->isGuest() ? [] : $this->assignees($canvas),
            'availableLabels' => $audience->isGuest()
                ? []
                : WorkspaceLabel::query()
                    ->where('workspace_id', $canvas->workspace_id)
                    ->orderBy('name')
                    ->get(['public_id', 'name', 'color'])
                    ->map(fn (WorkspaceLabel $label): array => [
                        'id' => $label->public_id,
                        'name' => $label->name,
                        'color' => $label->color,
                    ])->all(),
            'mentionSuggestions' => $audience->isGuest() ? [] : $this->mentionSuggestions($canvas),
            'decisions' => $this->reviewDecisions($canvas, $version),
            'viewportPresets' => [
                ['id' => 'desktop', 'label' => 'Desktop', 'width' => 1440, 'height' => 900],
                ['id' => 'tablet', 'label' => 'Tablet', 'width' => 768, 'height' => 1024],
                ['id' => 'mobile', 'label' => 'Mobile', 'width' => 390, 'height' => 844],
            ],
        ];
    }

    private function reviewDecisions(Canvas $canvas, ?CanvasVersion $version): array
    {
        return CanvasReviewDecision::query()
            ->where('canvas_id', $canvas->id)
            ->when($version, fn ($query) => $query->where('canvas_version_id', $version->id))
            ->with(['actor:id,name', 'guestIdentity:id,display_name'])
            ->latest()
            ->limit(50)
            ->get()
            ->map(fn (CanvasReviewDecision $decision): array => [
                'id' => $decision->public_id,
                'outcome' => $decision->outcome->value,
                'note' => $decision->note,
                'actorName' => $decision->actor?->name ?? $decision->guestIdentity?->display_name ?? 'Former reviewer',
                'actorType' => $decision->guest_identity_id !== null ? 'guest' : 'member',
                'createdAt' => $decision->created_at?->toISOString(),
            ])
            ->all();
    }

    private function highlightedThreadId(
        Canvas $canvas,
        ?CanvasVersion $version,
        ?string $highlightedThreadId,
        ReviewAudience $audience,
    ): ?string {
        if ($highlightedThreadId === null || $highlightedThreadId === '') {
            return null;
        }

        $query = $canvas->commentThreads()->where('public_id', $highlightedThreadId);
        if ($audience->isGuest()) {
            $query->where('visibility', CommentThread::VISIBILITY_PUBLIC);
        }
        if ($version) {
            $query->where('canvas_version_id', $version->id);
        }

        return $query->exists() ? $highlightedThreadId : null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function threads(
        Canvas $canvas,
        ?CanvasVersion $version,
        string $threadFilter,
        string $threadSort,
        User|GuestIdentity|null $viewer,
        string $threadLabelFilter,
        ReviewAudience $audience,
    ): array {
        // Permanent, per-canvas comment numbers (creation order) among threads this audience may see,
        // so a pin keeps its number regardless of sorting or filtering and guests see no gaps.
        // Archived threads keep their numbers, so deleting one never renumbers the rest.
        $numbers = $canvas->commentThreads()
            ->withoutGlobalScope(CommentThread::SCOPE_ACTIVE)
            ->when($audience->isGuest(), fn ($query) => $query->where('visibility', CommentThread::VISIBILITY_PUBLIC))
            ->orderBy('id')
            ->pluck('id')
            ->flip()
            ->map(fn (int $index): int => $index + 1);

        $threads = $canvas->commentThreads()
            ->when($version, fn ($query) => $query->where('canvas_version_id', $version->id))
            ->when($audience->isGuest(), fn ($query) => $query->where('visibility', CommentThread::VISIBILITY_PUBLIC))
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
                'guestIdentity:id,display_name',
                'assignee:id,public_id,name',
                'comments' => fn ($query) => $query
                    ->when($audience->isGuest(), fn ($commentQuery) => $commentQuery->where('visibility', Comment::VISIBILITY_PUBLIC))
                    ->oldest()
                    ->with(['author:id,name', 'guestIdentity:id,display_name', 'mentions.mentionedUser:id,public_id', 'reactions', 'attachments.asset']),
            ])
            ->limit(500)
            ->get();

        // Per-viewer read state, loaded once for the whole list.
        $lastReads = $viewer instanceof User
            ? CommentThreadRead::query()
                ->where('user_id', $viewer->id)
                ->whereIn('comment_thread_id', $threads->pluck('id'))
                ->pluck('last_read_at', 'comment_thread_id')
            : collect();

        return $threads
            ->map(function (CommentThread $thread) use ($viewer, $audience, $numbers, $lastReads): array {
                $lastRead = $lastReads->get($thread->id);

                return $this->threadPayload(
                    $thread,
                    $viewer,
                    $audience,
                    $numbers->get($thread->id),
                    $this->isUnread($thread, $viewer, $lastRead ? Carbon::parse($lastRead) : null),
                );
            })
            ->all();
    }

    public function threadPayload(
        CommentThread $thread,
        User|GuestIdentity|null $viewer,
        ReviewAudience $audience = ReviewAudience::Team,
        ?int $number = null,
        ?bool $unread = null,
    ): array {
        $comments = $thread->relationLoaded('comments')
            ? $thread->comments
            : $thread->comments()->oldest()->with(['author:id,name', 'guestIdentity:id,display_name'])->get();

        if ($audience->isGuest()) {
            $comments = $comments->where('visibility', Comment::VISIBILITY_PUBLIC);
        }

        $comments = $comments->sortBy('created_at')->values();
        $firstComment = $comments->first();

        return [
            'id' => $thread->public_id,
            // Lists pass a precomputed number; single-thread payloads (realtime broadcasts) compute it.
            'number' => $number ?? $this->threadNumber($thread, $audience),
            'unread' => $unread ?? false,
            'title' => $thread->title,
            'status' => $thread->status,
            'visibility' => $thread->visibility ?? CommentThread::VISIBILITY_PUBLIC,
            'priority' => $thread->priority ?? 'normal',
            'labels' => $audience->isGuest()
                ? []
                : array_values(array_filter($thread->labels ?? [], static fn ($label): bool => is_string($label) && $label !== '')),
            'createdAt' => $thread->created_at?->toISOString(),
            'updatedAt' => $thread->updated_at?->toISOString(),
            'hasScreenshot' => $thread->screenshot_asset_id !== null,
            // Changes whenever a new screenshot replaces the old one, so browsers don't show a cached copy.
            // Derived, so the internal asset id is never exposed.
            'screenshotVersion' => $thread->screenshot_asset_id === null
                ? null
                : substr(hash_hmac('sha256', 'comment-screenshot|'.$thread->screenshot_asset_id, (string) config('app.key')), 0, 12),
            'replyCount' => max(0, $comments->count() - 1),
            // Who is @mentioned in this thread (public ids). Members only: guests get no team directory.
            'mentionedUserIds' => $audience->isGuest()
                ? []
                : $comments
                    ->flatMap(fn (Comment $comment) => $comment->mentions->map(fn ($mention) => $mention->mentionedUser?->public_id))
                    ->filter()
                    ->unique()
                    ->values()
                    ->all(),
            'creator' => [
                'name' => $thread->creator?->name ?? $thread->guestIdentity?->display_name ?? 'Unknown user',
            ],
            'assignee' => ! $audience->isGuest() && $thread->assignee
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
                'client' => is_array(data_get($thread->anchor, 'client'))
                    ? [
                        'browser' => data_get($thread->anchor, 'client.browser'),
                        'os' => data_get($thread->anchor, 'client.os'),
                        'device' => data_get($thread->anchor, 'client.device'),
                    ]
                    : null,
                'element' => is_string(data_get($thread->anchor, 'element.selector'))
                    ? [
                        'selector' => (string) data_get($thread->anchor, 'element.selector'),
                        'offset' => [
                            'x' => (float) data_get($thread->anchor, 'element.offset.x', 0.5),
                            'y' => (float) data_get($thread->anchor, 'element.offset.y', 0.5),
                        ],
                    ]
                    : null,
                // Older anchors have no document point; derive it from the viewport point plus scroll.
                'document' => is_numeric(data_get($thread->anchor, 'document.x'))
                    ? ['x' => (int) data_get($thread->anchor, 'document.x'), 'y' => (int) data_get($thread->anchor, 'document.y')]
                    : [
                        'x' => (int) round((float) data_get($thread->anchor, 'normalized.x', 0) * (int) data_get($thread->anchor, 'viewport.width', 0) + (int) data_get($thread->anchor, 'scroll.x', 0)),
                        'y' => (int) round((float) data_get($thread->anchor, 'normalized.y', 0) * (int) data_get($thread->anchor, 'viewport.height', 0) + (int) data_get($thread->anchor, 'scroll.y', 0)),
                    ],
            ],
            'firstComment' => $firstComment
                ? [
                    'body' => $firstComment->deleted_at !== null ? 'This comment was deleted.' : $firstComment->body,
                    'authorName' => $firstComment->author?->name ?? $firstComment->guestIdentity?->display_name ?? 'Unknown user',
                    'createdAt' => $firstComment->created_at?->toISOString(),
                    'isDeleted' => $firstComment->deleted_at !== null,
                ]
                : null,
            'comments' => $comments
                ->map(fn (Comment $comment): array => $this->commentPayload($comment, $viewer))
                ->all(),
        ];
    }

    /**
     * Guests may only change their own public comments; the caller passes a guest
     * viewer only while the canvas still accepts guest comments.
     */
    private function viewerCan(string $ability, Comment $comment, User|GuestIdentity|null $viewer): bool
    {
        if ($viewer instanceof GuestIdentity) {
            return $comment->deleted_at === null
                && $comment->guest_identity_id !== null
                && $comment->guest_identity_id === $viewer->id
                && $comment->visibility === Comment::VISIBILITY_PUBLIC;
        }

        return $viewer !== null && $viewer->can($ability, $comment);
    }

    /**
     * A thread is unread for a member when someone else commented after the member last opened it.
     * Guests have no account and no read state.
     */
    public function isUnread(CommentThread $thread, User|GuestIdentity|null $viewer, ?Carbon $lastReadAt): bool
    {
        if (! $viewer instanceof User) {
            return false;
        }

        $latestFromOthers = $thread->comments
            ->filter(fn (Comment $comment): bool => $comment->deleted_at === null && $comment->author_user_id !== $viewer->id)
            ->max('created_at');

        return $latestFromOthers !== null && ($lastReadAt === null || $latestFromOthers->gt($lastReadAt));
    }

    /**
     * Permanent per-canvas comment number: creation order among threads the audience can see.
     */
    public function threadNumber(CommentThread $thread, ReviewAudience $audience = ReviewAudience::Team): int
    {
        return CommentThread::query()
            ->withoutGlobalScope(CommentThread::SCOPE_ACTIVE)
            ->where('canvas_id', $thread->canvas_id)
            ->where('id', '<=', $thread->id)
            ->when($audience->isGuest(), fn ($query) => $query->where('visibility', CommentThread::VISIBILITY_PUBLIC))
            ->count();
    }

    /**
     * Reaction counts per emoji (fixed order) and whether the viewer reacted. Never reveals who reacted.
     *
     * @return list<array{emoji: string, count: int, reacted: bool}>
     */
    private function reactionSummary(Comment $comment, User|GuestIdentity|null $viewer): array
    {
        $reactions = $comment->relationLoaded('reactions') ? $comment->reactions : $comment->reactions()->get();
        $summary = [];

        foreach (CommentReaction::ALLOWED as $emoji) {
            $matching = $reactions->where('emoji', $emoji);
            if ($matching->isEmpty()) {
                continue;
            }

            $summary[] = [
                'emoji' => $emoji,
                'count' => $matching->count(),
                'reacted' => match (true) {
                    $viewer instanceof User => $matching->contains('user_id', $viewer->id),
                    $viewer instanceof GuestIdentity => $matching->contains('guest_identity_id', $viewer->id),
                    default => false,
                },
            ];
        }

        return $summary;
    }

    public function commentPayload(Comment $comment, User|GuestIdentity|null $viewer): array
    {
        $deleted = $comment->deleted_at !== null;

        return [
            'id' => $comment->public_id,
            'body' => $deleted ? 'This comment was deleted.' : $comment->body,
            'authorName' => $comment->author?->name ?? $comment->guestIdentity?->display_name ?? 'Unknown user',
            'createdAt' => $comment->created_at?->toISOString(),
            'editedAt' => $comment->edited_at?->toISOString(),
            'deletedAt' => $comment->deleted_at?->toISOString(),
            'isDeleted' => $deleted,
            'kind' => data_get($comment->metadata, 'kind'),
            'suggestion' => $comment->deleted_at === null ? data_get($comment->metadata, 'suggestion') : null,
            'reactions' => $this->reactionSummary($comment, $viewer),
            'attachments' => $deleted ? [] : ($comment->relationLoaded('attachments') ? $comment->attachments : $comment->attachments()->with('asset')->get())
                ->filter(fn (CommentAttachment $attachment): bool => $attachment->asset !== null)
                ->map(fn (CommentAttachment $attachment): array => [
                    'id' => $attachment->public_id,
                    'name' => $attachment->asset->original_name ?: 'attachment',
                    'size' => (int) $attachment->asset->size_bytes,
                    'mime' => $attachment->asset->mime_type,
                    'isImage' => str_starts_with((string) $attachment->asset->mime_type, 'image/'),
                ])
                ->values()
                ->all(),
            'visibility' => $comment->visibility ?? Comment::VISIBILITY_PUBLIC,
            'canUpdate' => $this->viewerCan('update', $comment, $viewer),
            'canDelete' => $this->viewerCan('delete', $comment, $viewer),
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
    private function threadCounts(Canvas $canvas, ?CanvasVersion $version, ReviewAudience $audience): array
    {
        $grouped = $canvas->commentThreads()
            ->when($version, fn ($query) => $query->where('canvas_version_id', $version->id))
            ->when($audience->isGuest(), fn ($query) => $query->where('visibility', CommentThread::VISIBILITY_PUBLIC))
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

    private function proxyState(Canvas $canvas, array $iframeState, ReviewAudience $audience = ReviewAudience::Team): array
    {
        $targetHost = parse_url($canvas->normalized_url, PHP_URL_HOST);
        $isLocalFixture = in_array($targetHost, ['127.0.0.1', 'localhost'], true);
        $proxyOrigin = app(ReviewProxyOrigin::class);

        // Uploaded sites (ADR-011): only ever from the proxy origin, which serves the stored files.
        if ($canvas->type === Canvas::TYPE_SITE) {
            $kind = $audience->isGuest() ? ReviewProxyOrigin::KIND_GUEST : ReviewProxyOrigin::KIND_MEMBER;

            return $proxyOrigin->enabled() ? [
                'state' => 'available',
                'canAttempt' => true,
                'src' => $proxyOrigin->urlFor($canvas, $kind, '/'),
                'origin' => $proxyOrigin->originFor($canvas, $kind),
                'preferred' => true,
                'reason' => 'uploaded_site',
                'safeMessage' => 'The uploaded site is shown from CanvasCue\'s isolated review origin.',
                'sandbox' => ['allow-scripts', 'allow-same-origin', 'allow-forms', 'allow-popups'],
            ] : [
                'state' => 'not_available',
                'canAttempt' => false,
                'src' => null,
                'origin' => null,
                'preferred' => false,
                'reason' => 'site_requires_proxy',
                'safeMessage' => 'Uploaded sites need the review proxy domain. Ask your administrator to set CANVASCUE_PROXY_DOMAIN.',
                'sandbox' => [],
            ];
        }

        // Extension-only canvases (intranet/private sites) are never fetched by the server.
        if (! $canvas->serverMayFetch()) {
            return [
                'state' => 'not_available',
                'canAttempt' => false,
                'src' => null,
                'origin' => null,
                'preferred' => false,
                'reason' => 'extension_only',
                'safeMessage' => 'This site is reviewed with the CanvasCue browser extension.',
                'sandbox' => [],
            ];
        }

        // ADR-007: serve the site from its own capability origin, for both Browse and Comment mode.
        // Only reached after the calling controller authorized this viewer for the canvas.
        if ($proxyOrigin->enabled() && ! $isLocalFixture) {
            $kind = $audience->isGuest() ? ReviewProxyOrigin::KIND_GUEST : ReviewProxyOrigin::KIND_MEMBER;

            return [
                'state' => 'available',
                'canAttempt' => true,
                'src' => $proxyOrigin->urlFor($canvas, $kind),
                'origin' => $proxyOrigin->originFor($canvas, $kind),
                'preferred' => true,
                'reason' => 'separate_origin_proxy',
                'safeMessage' => 'The website is shown through CanvasCue\'s review proxy.',
                'sandbox' => ['allow-scripts', 'allow-same-origin', 'allow-forms', 'allow-popups'],
            ];
        }

        $stored = data_get($canvas->settings, 'review_surface.iframe');
        $iframeWasChecked = is_array($stored) && in_array((string) ($stored['state'] ?? ''), ['candidate', 'blocked'], true);
        $canAttempt = $iframeWasChecked && ! $isLocalFixture;

        return [
            'state' => $canAttempt ? 'available' : 'not_available',
            'canAttempt' => $canAttempt,
            'src' => $canAttempt ? route('canvases.review.proxy', $canvas->public_id) : null,
            'origin' => null,
            'preferred' => false,
            'reason' => $canAttempt ? 'comment_bridge_available' : 'iframe_check_required',
            'safeMessage' => $canAttempt
                ? 'A controlled proxy preview is available for anchored commenting.'
                : 'Run the iframe preview check before attempting controlled proxy preview.',
            'sandbox' => [
                'allow-scripts',
                'allow-forms',
                'allow-popups',
            ],
        ];
    }
}
