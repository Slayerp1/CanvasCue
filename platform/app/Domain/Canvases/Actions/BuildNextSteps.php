<?php

namespace App\Domain\Canvases\Actions;

use App\Domain\Activity\ActivityLabels;
use App\Models\Activity;
use App\Models\Canvas;
use App\Models\CanvasInvitation;
use App\Models\CanvasReminder;
use App\Models\CanvasReviewDecision;
use App\Models\Comment;
use App\Models\CommentThread;
use App\Models\GuestIdentity;
use App\Models\LinkIssue;
use App\Models\LinkScan;

/**
 * Owner-facing "Next steps" for a canvas: a one-line summary, reviewer progress, suggested setup actions and
 * recent activity. Callers must authorize the viewer to manage the canvas (it includes reviewer emails).
 */
class BuildNextSteps
{
    /**
     * @return array<string, mixed>
     */
    public function handle(Canvas $canvas): array
    {
        $reviewers = $this->reviewers($canvas);
        $threadCounts = CommentThread::query()->where('canvas_id', $canvas->id)
            ->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $open = (int) ($threadCounts['open'] ?? 0) + (int) ($threadCounts['in_progress'] ?? 0) + (int) ($threadCounts['in_review'] ?? 0);

        $waiting = count(array_filter($reviewers, fn (array $row): bool => in_array($row['status'], ['invited', 'opened'], true)));

        return [
            'summary' => $this->summary($canvas, $reviewers, $open, (int) ($threadCounts['resolved'] ?? 0)),
            'approvals' => [
                'approved' => count(array_filter($reviewers, fn (array $row): bool => $row['status'] === 'approved')),
                'total' => count($reviewers),
            ],
            'reviewers' => $reviewers,
            'suggestions' => $this->suggestions($canvas, $waiting),
            'activity' => $this->activity($canvas),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function reviewers(Canvas $canvas): array
    {
        $identities = GuestIdentity::query()->where('canvas_id', $canvas->id)->get();
        $commentCounts = Comment::query()
            ->whereNotNull('guest_identity_id')
            ->whereIn('guest_identity_id', $identities->pluck('id'))
            ->selectRaw('guest_identity_id, count(*) as total')->groupBy('guest_identity_id')
            ->pluck('total', 'guest_identity_id');
        // Decisions belong to a review round: only the current version's count.
        $decisions = CanvasReviewDecision::query()->where('canvas_id', $canvas->id)->where('canvas_version_id', $this->currentVersionId($canvas))->latest()->get();
        $rows = [];
        $seenIdentityIds = [];

        $status = function (?GuestIdentity $identity, bool $accepted) use ($commentCounts, $decisions): string {
            if ($identity !== null) {
                $decision = $decisions->firstWhere('guest_identity_id', $identity->id);
                if ($decision !== null) {
                    return $decision->outcome->value;
                }
                if (($commentCounts[$identity->id] ?? 0) > 0) {
                    return 'commented';
                }
                if ($identity->last_seen_at !== null) {
                    return 'opened';
                }
            }

            return $accepted ? 'opened' : 'invited';
        };

        $invitations = CanvasInvitation::query()->where('canvas_id', $canvas->id)->whereNull('revoked_at')->latest()->get();
        foreach ($invitations as $invitation) {
            $identity = $identities->first(fn (GuestIdentity $guest) => $guest->email !== null && strcasecmp($guest->email, $invitation->email) === 0);
            if ($identity) {
                $seenIdentityIds[] = $identity->id;
            }
            $rows[] = [
                'key' => 'invitation-'.$invitation->public_id,
                'name' => $identity?->display_name ?? $invitation->email,
                'email' => $invitation->email,
                'status' => $status($identity, $invitation->accepted_at !== null),
                'lastSeenAt' => $identity?->last_seen_at?->toISOString(),
            ];
        }

        // Share-link guests who were never invited by email.
        foreach ($identities->whereNotIn('id', $seenIdentityIds) as $identity) {
            $rows[] = [
                'key' => 'guest-'.$identity->public_id,
                'name' => $identity->display_name,
                'email' => $identity->email,
                'status' => $status($identity, true),
                'lastSeenAt' => $identity->last_seen_at?->toISOString(),
            ];
        }

        return $rows;
    }

    /**
     * @param  list<array<string, mixed>>  $reviewers
     */
    private function summary(Canvas $canvas, array $reviewers, int $open, int $resolved): string
    {
        $latest = CanvasReviewDecision::query()->where('canvas_id', $canvas->id)->where('canvas_version_id', $this->currentVersionId($canvas))->latest()->with(['actor:id,name', 'guestIdentity:id,display_name'])->first();
        if ($canvas->status === Canvas::STATUS_REVIEW_FINISHED && $latest) {
            $who = $latest->actor?->name ?? $latest->guestIdentity?->display_name ?? 'a reviewer';

            return $latest->outcome->value === 'approved' ? "Approved by {$who}." : "{$who} requested changes.";
        }

        $waiting = count(array_filter($reviewers, fn (array $row): bool => in_array($row['status'], ['invited', 'opened'], true)));
        if ($reviewers === []) {
            return 'No reviewers invited yet. Share the canvas to start collecting feedback.';
        }
        if ($waiting > 0) {
            return "Waiting on {$waiting} ".($waiting === 1 ? 'reviewer' : 'reviewers').' to leave feedback.';
        }

        return "{$open} open ".($open === 1 ? 'comment' : 'comments').", {$resolved} resolved.";
    }

    /**
     * Each suggestion names the action the panel runs: "share" opens Share, "links" opens the broken-link
     * list, "nudge" emails reviewers who have not responded.
     *
     * @return list<array{key: string, label: string, done: bool, action: string}>
     */
    private function suggestions(Canvas $canvas, int $waiting): array
    {
        $hasInvites = CanvasInvitation::query()->where('canvas_id', $canvas->id)->whereNull('revoked_at')->exists()
            || $canvas->guest_access_mode !== Canvas::GUEST_ACCESS_DISABLED;
        $hasReminders = CanvasReminder::query()->where('canvas_id', $canvas->id)->whereNull('cancelled_at')->exists();

        $suggestions = [];
        $issues = $this->openLinkIssues($canvas);
        if ($issues > 0) {
            $suggestions[] = ['key' => 'links', 'label' => "Review {$issues} site ".($issues === 1 ? 'issue' : 'issues'), 'done' => false, 'action' => 'links'];
        }
        if ($waiting > 0) {
            $suggestions[] = ['key' => 'nudge', 'label' => 'Nudge reviewers who haven’t responded', 'done' => false, 'action' => 'nudge'];
        }

        return [
            ...$suggestions,
            ['key' => 'invite', 'label' => 'Invite reviewers or share a link', 'done' => $hasInvites, 'action' => 'share'],
            ['key' => 'deadline', 'label' => 'Set a feedback deadline', 'done' => $canvas->feedback_deadline_at !== null, 'action' => 'share'],
            ['key' => 'reminders', 'label' => 'Schedule reminder emails', 'done' => $hasReminders, 'action' => 'share'],
            ['key' => 'password', 'label' => 'Protect the link with a password', 'done' => $canvas->password_hash !== null, 'action' => 'share'],
        ];
    }

    /** Unhandled issues from the latest finished broken-link scan. */
    private function openLinkIssues(Canvas $canvas): int
    {
        $scanId = LinkScan::query()->where('canvas_id', $canvas->id)->where('status', 'done')->latest('id')->value('id');

        return $scanId ? LinkIssue::query()->where('link_scan_id', $scanId)->whereNull('fixed_at')->count() : 0;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function activity(Canvas $canvas): array
    {
        $threadIds = CommentThread::query()->where('canvas_id', $canvas->id)->pluck('id');

        return Activity::query()
            ->where('workspace_id', $canvas->workspace_id)
            ->where(function ($query) use ($canvas, $threadIds): void {
                $query->where(fn ($q) => $q->where('subject_type', $canvas->getMorphClass())->where('subject_id', $canvas->id))
                    ->orWhere(fn ($q) => $q->where('subject_type', (new CommentThread)->getMorphClass())->whereIn('subject_id', $threadIds))
                    ->orWhere('properties->canvas_public_id', $canvas->public_id);
            })
            ->with(['actor:id,name', 'guestActor:id,display_name'])
            ->latest()
            ->limit(30)
            ->get()
            ->map(fn (Activity $activity): array => [
                'id' => $activity->public_id,
                'label' => ActivityLabels::for($activity->event_type),
                'actor' => $activity->actor?->name ?? $activity->guestActor?->display_name ?? 'Someone',
                'at' => $activity->created_at?->toISOString(),
            ])
            ->all();
    }

    private function currentVersionId(Canvas $canvas): ?int
    {
        return $canvas->versions()->orderByDesc('version_number')->value('id');
    }
}
