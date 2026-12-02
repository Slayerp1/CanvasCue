<?php

use App\Domain\Canvases\Actions\CreateCanvasVersion;
use App\Domain\Canvases\Actions\UpdateCanvasAccessSettings;
use App\Models\Activity;
use App\Models\Canvas;

test('creating a canvas version records an atomic privacy-safe activity', function () {
    [, , $canvas, , $owner] = createCommentableCanvas();

    $version = app(CreateCanvasVersion::class)->execute($canvas, $owner);

    expect($version->version_number)->toBe(2)
        ->and($version->created_by_user_id)->toBe($owner->id);

    $activity = Activity::query()->where('event_type', 'canvas.version_created')->sole();
    expect($activity->properties)->toMatchArray([
        'canvas_public_id' => $canvas->public_id,
        'version_public_id' => $version->public_id,
        'version_number' => 2,
    ])->and(json_encode($activity->properties))
        ->not->toContain($canvas->source_url);
});

test('changing a feedback deadline records only allowlisted deadline metadata', function () {
    [, , $canvas, , $owner] = createCommentableCanvas();
    $deadline = now()->addDays(3);

    app(UpdateCanvasAccessSettings::class)->handle(
        $canvas,
        $owner,
        Canvas::GUEST_ACCESS_LINK,
        true,
        'private-password',
        $deadline,
    );

    $activity = Activity::query()->where('event_type', 'canvas.feedback_deadline_changed')->sole();
    expect($activity->properties['previous_feedback_deadline_at'])->toBeNull()
        ->and($activity->properties['feedback_deadline_at'])->toBe($deadline->format(DATE_ATOM))
        ->and(json_encode($activity->properties))->not->toContain('private-password');
});
