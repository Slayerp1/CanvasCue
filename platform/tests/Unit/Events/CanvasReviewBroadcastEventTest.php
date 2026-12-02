<?php

use App\Events\ReviewFinished;
use App\Events\ReviewReopened;
use App\Models\Canvas;
use App\Models\User;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

test('review lifecycle events are committed outage-safe broadcasts', function (string $eventClass, string $status) {
    $canvas = new Canvas;
    $canvas->setDateFormat('Y-m-d H:i:s');
    $canvas->setRawAttributes([
        'public_id' => '01REVIEWCANVASTESTPUBLICID',
        'status' => $status,
        'review_finished_at' => $status === Canvas::STATUS_REVIEW_FINISHED ? '2026-08-08 12:00:00' : null,
    ]);
    $actor = new User;
    $actor->forceFill([
        'public_id' => '01REVIEWACTORTESTPUBLICID',
        'name' => 'Review Actor',
        'email' => 'private@example.test',
    ]);

    $event = new $eventClass($canvas, $actor);
    $payload = $event->broadcastWith();

    expect(is_subclass_of($eventClass, ShouldBroadcastNow::class))->toBeTrue()
        ->and(is_subclass_of($eventClass, ShouldDispatchAfterCommit::class))->toBeTrue()
        ->and(is_subclass_of($eventClass, ShouldRescue::class))->toBeTrue()
        ->and($event->broadcastOn())->toHaveCount(1)
        ->and($event->broadcastOn()[0]->name)->toBe('presence-canvas.'.$canvas->public_id)
        ->and($payload['canvas']['id'])->toBe($canvas->public_id)
        ->and($payload['canvas']['status'])->toBe($status)
        ->and($payload['actor'])->toBe([
            'id' => $actor->public_id,
            'name' => $actor->name,
        ])
        ->and($payload)->not->toHaveKey('email')
        ->and(json_encode($payload))->not->toContain($actor->email);
})->with([
    [ReviewFinished::class, Canvas::STATUS_REVIEW_FINISHED],
    [ReviewReopened::class, Canvas::STATUS_ACTIVE],
]);
