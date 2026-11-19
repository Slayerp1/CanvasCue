<?php

namespace App\Domain\Canvases\Actions;

use App\Domain\Activity\Actions\RecordActivity;
use App\Domain\Analytics\Actions\RecordProductAnalyticsEvent;
use App\Domain\Analytics\Enums\ProductAnalyticsEventName;
use App\Domain\Canvases\Enums\ReviewDecisionOutcome;
use App\Domain\Notifications\Actions\NotifyCanvasReviewDecisionOwner;
use App\Events\ReviewFinished;
use App\Models\Canvas;
use App\Models\CanvasReviewDecision;
use App\Models\CanvasVersion;
use App\Models\GuestIdentity;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Throwable;

class FinishCanvasReview
{
    public function __construct(
        private readonly RecordActivity $recordActivity,
        private readonly NotifyCanvasReviewDecisionOwner $notifyCanvasReviewDecisionOwner,
        private readonly RecordProductAnalyticsEvent $recordAnalytics,
    ) {}

    public function handle(
        Canvas $canvas,
        User|GuestIdentity $actor,
        ReviewDecisionOutcome $outcome = ReviewDecisionOutcome::Approved,
        ?string $note = null,
        ?CanvasVersion $version = null,
    ): CanvasReviewDecision {
        abort_unless(
            $actor instanceof User ? $actor->can('update', $canvas) : $actor->canvas_id === $canvas->id,
            403,
        );

        $decision = DB::transaction(function () use ($canvas, $actor, $outcome, $note, $version): CanvasReviewDecision {
            $lockedCanvas = Canvas::query()->lockForUpdate()->findOrFail($canvas->id);
            abort_unless(
                $lockedCanvas->status === Canvas::STATUS_ACTIVE && $lockedCanvas->archived_at === null,
                409,
                'This review is not active.',
            );

            $currentVersion = CanvasVersion::query()
                ->where('canvas_id', $lockedCanvas->id)
                ->orderByDesc('version_number')
                ->lockForUpdate()
                ->firstOrFail();

            abort_if($version !== null && $version->id !== $currentVersion->id, 409, 'Only the current version can receive a review decision.');
            abort_unless($currentVersion->status === Canvas::STATUS_ACTIVE, 409, 'This version is not active.');

            $decision = CanvasReviewDecision::query()->create([
                'workspace_id' => $lockedCanvas->workspace_id,
                'canvas_id' => $lockedCanvas->id,
                'canvas_version_id' => $currentVersion->id,
                'actor_user_id' => $actor instanceof User ? $actor->id : null,
                'guest_identity_id' => $actor instanceof GuestIdentity ? $actor->id : null,
                'outcome' => $outcome,
                'note' => $note,
            ]);

            $finishedAt = now();
            $currentVersion->update([
                'status' => Canvas::STATUS_REVIEW_FINISHED,
                'review_finished_at' => $finishedAt,
            ]);
            $lockedCanvas->update([
                'status' => Canvas::STATUS_REVIEW_FINISHED,
                'review_finished_at' => $finishedAt,
            ]);

            $this->recordActivity->handle(
                $lockedCanvas->workspace_id,
                $actor,
                $decision,
                $outcome === ReviewDecisionOutcome::Approved ? 'review.approved' : 'review.changes_requested',
                [
                    'canvas_public_id' => $lockedCanvas->public_id,
                    'canvas_version_public_id' => $currentVersion->public_id,
                    'decision_public_id' => $decision->public_id,
                    'outcome' => $outcome->value,
                ],
            );

            ReviewFinished::dispatch($lockedCanvas->refresh(), $actor, $decision);

            return $decision;
        });

        $this->recordAnalytics->recordBestEffort(
            $canvas->workspace,
            $actor,
            ProductAnalyticsEventName::ReviewFinished,
            [
                'actor_type' => $actor instanceof User ? 'member' : 'guest',
                'outcome' => $outcome->value,
            ],
        );

        try {
            $this->notifyCanvasReviewDecisionOwner->handle($decision, $actor);
        } catch (Throwable $exception) {
            report($exception);
        }

        return $decision;
    }
}
