<?php

use App\Events\CommentCreated;
use App\Events\CommentDeleted;
use App\Events\CommentThreadCreated;
use App\Events\CommentThreadStatusUpdated;
use App\Events\CommentThreadTriageUpdated;
use App\Events\CommentThreadUpdated;
use App\Events\CommentUpdated;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

test('comment broadcast events are immediate only after the database transaction commits', function (string $eventClass) {
    expect(is_subclass_of($eventClass, ShouldBroadcastNow::class))->toBeTrue()
        ->and(is_subclass_of($eventClass, ShouldDispatchAfterCommit::class))->toBeTrue()
        ->and(is_subclass_of($eventClass, ShouldRescue::class))->toBeTrue();
})->with([
    CommentThreadCreated::class,
    CommentThreadUpdated::class,
    CommentThreadStatusUpdated::class,
    CommentThreadTriageUpdated::class,
    CommentCreated::class,
    CommentUpdated::class,
    CommentDeleted::class,
]);
