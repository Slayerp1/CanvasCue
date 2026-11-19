<?php

use App\Domain\Activity\Actions\RecordActivity;
use App\Domain\Analytics\Actions\RecordProductAnalyticsEvent;
use App\Domain\Analytics\Enums\ProductAnalyticsEventName;
use App\Domain\Canvases\Actions\FinishCanvasReview;
use App\Domain\Canvases\Enums\ReviewDecisionOutcome;
use App\Domain\Comments\Actions\CreateCommentReply;
use App\Domain\Comments\Actions\CreateCommentThread;
use App\Models\Activity;
use App\Models\CanvasReviewDecision;
use App\Models\Comment;
use App\Models\CommentThread;
use App\Models\GuestIdentity;
use App\Models\ProductAnalyticsEvent;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;

function analyticsAnchor(): array
{
    return [
        'normalized' => ['x' => 0.25, 'y' => 0.75],
        'viewport' => ['width' => 1440, 'height' => 900],
        'route' => ['path' => '/private/path', 'title' => 'Sensitive page title'],
        'scroll' => ['x' => 0, 'y' => 200],
    ];
}

test('allowlisted member and guest product actions record anonymous categorical analytics', function () {
    config()->set('canvascue.analytics.enabled', true);
    bindCanvasUrlSafety();
    [$creationWorkspace, $project, $creator] = createCanvasCreationProject();

    $this->actingAs($creator)->post(route('projects.canvases.store', $project->public_id), [
        'title' => 'Private Canvas Title',
        'source_url' => 'https://example.com/private?token=secret',
    ])->assertRedirect();

    [, , $commentCanvas, $member] = createCommentableCanvas();
    $thread = app(CreateCommentThread::class)->handle(
        $commentCanvas,
        $member,
        analyticsAnchor(),
        'Private member comment body.',
    );
    app(CreateCommentReply::class)->handle($thread, $member, 'Private member reply body.');

    $guest = GuestIdentity::query()->create([
        'canvas_id' => $commentCanvas->id,
        'display_name' => 'Private Guest Name',
        'email' => 'private-guest@example.test',
        'browser_token_hash' => hash('sha256', 'private-guest-token'),
    ]);
    app(CreateCommentThread::class)->handle(
        $commentCanvas,
        $guest,
        analyticsAnchor(),
        'Private guest comment body.',
    );
    app(CreateCommentReply::class)->handle($thread, $guest, 'Private guest reply body.');

    [, , $memberReviewCanvas, $reviewer] = createCommentableCanvas();
    app(FinishCanvasReview::class)->handle(
        $memberReviewCanvas,
        $reviewer,
        ReviewDecisionOutcome::ChangesRequested,
        'Private review decision note.',
    );

    [, , $guestReviewCanvas] = createCommentableCanvas();
    $reviewGuest = GuestIdentity::query()->create([
        'canvas_id' => $guestReviewCanvas->id,
        'display_name' => 'Another Private Guest',
        'email' => 'another-private@example.test',
        'browser_token_hash' => hash('sha256', 'another-private-token'),
    ]);
    app(FinishCanvasReview::class)->handle($guestReviewCanvas, $reviewGuest);

    $events = ProductAnalyticsEvent::query()->orderBy('id')->get();
    expect($events->pluck('event_name')->all())->toBe([
        ProductAnalyticsEventName::CanvasCreated->value,
        ProductAnalyticsEventName::CommentThreadCreated->value,
        ProductAnalyticsEventName::CommentReplyCreated->value,
        ProductAnalyticsEventName::CommentThreadCreated->value,
        ProductAnalyticsEventName::CommentReplyCreated->value,
        ProductAnalyticsEventName::ReviewFinished->value,
        ProductAnalyticsEventName::ReviewFinished->value,
    ])->and($events->pluck('properties')->map(fn (array $properties): array => Arr::sortRecursive($properties))->all())->toBe(array_map(fn (array $properties): array => Arr::sortRecursive($properties), [
        ['canvas_type' => 'website'],
        ['actor_type' => 'member'],
        ['actor_type' => 'member'],
        ['actor_type' => 'guest'],
        ['actor_type' => 'guest'],
        ['actor_type' => 'member', 'outcome' => 'changes_requested'],
        ['actor_type' => 'guest', 'outcome' => 'approved'],
    ]));

    $serialized = json_encode($events->map->toArray());
    expect($serialized)->not->toContain('Private Canvas Title')
        ->not->toContain('example.com')
        ->not->toContain('private/path')
        ->not->toContain('Sensitive page title')
        ->not->toContain('comment body')
        ->not->toContain('reply body')
        ->not->toContain('decision note')
        ->not->toContain('private-guest@example.test')
        ->not->toContain($guest->public_id)
        ->not->toContain($creationWorkspace->public_id);
});

test('analytics failures never undo committed product actions', function () {
    config()->set('canvascue.analytics.enabled', true);
    Log::spy();
    app()->instance(RecordProductAnalyticsEvent::class, new class extends RecordProductAnalyticsEvent
    {
        public function handle(
            Workspace $workspace,
            User|GuestIdentity $actor,
            ProductAnalyticsEventName $event,
            array $properties,
        ): ?ProductAnalyticsEvent {
            throw new RuntimeException('Analytics storage unavailable with private@example.test.');
        }
    });

    bindCanvasUrlSafety();
    [$workspace, $project, $creator] = createCanvasCreationProject();
    $this->actingAs($creator)->post(route('projects.canvases.store', $project->public_id), [
        'source_url' => 'https://example.com',
    ])->assertRedirect();

    [, , $canvas, $member] = createCommentableCanvas();
    $thread = app(CreateCommentThread::class)->handle($canvas, $member, analyticsAnchor(), 'Persisted thread body.');
    $reply = app(CreateCommentReply::class)->handle($thread, $member, 'Persisted reply body.');

    [, , $reviewCanvas, $reviewer] = createCommentableCanvas();
    $decision = app(FinishCanvasReview::class)->handle($reviewCanvas, $reviewer);

    expect($workspace->canvases()->count())->toBe(1)
        ->and($thread->exists)->toBeTrue()
        ->and($reply->exists)->toBeTrue()
        ->and($decision->exists)->toBeTrue()
        ->and($reviewCanvas->refresh()->status)->toBe('review_finished')
        ->and(ProductAnalyticsEvent::query()->count())->toBe(0);

    Log::shouldHaveReceived('warning')->times(4)->with(
        'product_analytics.record_failed',
        Mockery::on(function (array $context): bool {
            expect($context['exception_class'])->toBe(RuntimeException::class)
                ->and($context)->toHaveKeys(['workspace_public_id', 'event_name'])
                ->not->toHaveKeys(['message', 'email', 'body', 'url', 'token'])
                ->and(json_encode($context))->not->toContain('private@example.test')
                ->not->toContain('Analytics storage unavailable');

            return true;
        }),
    );
});

test('rolled back product actions cannot leave ghost analytics events', function () {
    config()->set('canvascue.analytics.enabled', true);
    app()->instance(RecordActivity::class, new class extends RecordActivity
    {
        public function handle(
            int $workspaceId,
            User|GuestIdentity|null $actor,
            Model $subject,
            string $eventType,
            array $properties = [],
        ): Activity {
            throw new RuntimeException('Activity storage unavailable.');
        }
    });

    [, , $canvas, $member] = createCommentableCanvas();
    expect(fn () => app(CreateCommentThread::class)->handle(
        $canvas,
        $member,
        analyticsAnchor(),
        'This thread must roll back.',
    ))->toThrow(RuntimeException::class, 'Activity storage unavailable.');

    [, , $reviewCanvas, $reviewer] = createCommentableCanvas();
    expect(fn () => app(FinishCanvasReview::class)->handle($reviewCanvas, $reviewer))
        ->toThrow(RuntimeException::class, 'Activity storage unavailable.');

    expect(CommentThread::query()->count())->toBe(0)
        ->and(Comment::query()->count())->toBe(0)
        ->and(CanvasReviewDecision::query()->count())->toBe(0)
        ->and(ProductAnalyticsEvent::query()->count())->toBe(0);
});
