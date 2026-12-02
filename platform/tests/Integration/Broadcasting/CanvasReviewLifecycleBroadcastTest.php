<?php

use App\Domain\Canvases\Actions\FinishCanvasReview;
use App\Domain\Canvases\Actions\ReopenCanvasReview;
use App\Events\ReviewFinished;
use App\Events\ReviewReopened;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

uses(TestCase::class, DatabaseMigrations::class);

test('finish and reopen actions dispatch their events after their transactions commit', function () {
    [, , $canvas, $owner] = createCommentableCanvas();
    Event::fake([ReviewFinished::class, ReviewReopened::class]);

    app(FinishCanvasReview::class)->handle($canvas, $owner);

    Event::assertDispatched(ReviewFinished::class, fn (ReviewFinished $event): bool => $event->canvas->is($canvas));

    app(ReopenCanvasReview::class)->handle($canvas, $owner);

    Event::assertDispatched(ReviewReopened::class, fn (ReviewReopened $event): bool => $event->canvas->is($canvas));
});
