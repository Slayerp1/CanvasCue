<?php

use App\Models\Canvas;
use App\Models\CommentThread;
use Inertia\Testing\AssertableInertia as Assert;

function createProjectlessCanvas(): array
{
    [$workspace, , $canvas, $member] = createCommentableCanvas();
    $canvas->forceFill(['project_id' => null, 'status' => Canvas::STATUS_ACTIVE])->save();

    return [$workspace, $canvas->refresh(), $member];
}

test('members can open the review page of a canvas that has no project', function () {
    [, $canvas, $member] = createProjectlessCanvas();

    $this->actingAs($member)
        ->get(route('canvases.review', $canvas->public_id))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('canvases/review')
            ->where('canvas.id', $canvas->public_id)
            ->where('canvas.project', null)
            ->where('isGuest', false));
});

test('members can comment on a canvas that has no project', function () {
    [, $canvas, $member] = createProjectlessCanvas();

    $this->actingAs($member)
        ->post(route('canvases.review.comment-threads.store', $canvas->public_id), [
            'body' => 'Feedback on a project-less canvas.',
            'anchor' => [
                'normalized' => ['x' => 0.5, 'y' => 0.5],
                'viewport' => ['width' => 1280, 'height' => 800],
            ],
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    expect(CommentThread::query()->where('canvas_id', $canvas->id)->count())->toBe(1);
});

test('the canvas details page works for a canvas that has no project', function () {
    [, $canvas, $member] = createProjectlessCanvas();

    $this->actingAs($member)
        ->get(route('canvases.show', $canvas->public_id))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('canvas.project', null));
});

test('anonymous visitors are sent to login for a project-less canvas', function () {
    [, $canvas] = createProjectlessCanvas();

    $this->get(route('canvases.review', $canvas->public_id))->assertRedirect(route('login'));
});

test('another workspace cannot open a project-less canvas', function () {
    [, $canvas] = createProjectlessCanvas();

    $this->actingAs(createOutsider())
        ->get(route('canvases.review', $canvas->public_id))
        ->assertForbidden();
});
