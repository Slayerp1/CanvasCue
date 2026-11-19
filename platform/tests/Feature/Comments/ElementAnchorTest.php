<?php

use App\Models\CommentThread;
use Inertia\Testing\AssertableInertia as Assert;

function elementAnchorPayload(array $selection = []): array
{
    return [
        'normalized' => ['x' => 0.4424, 'y' => 0.2038],
        'viewport' => ['width' => 1268, 'height' => 888],
        'route' => ['path' => '/blog/post', 'title' => 'Post'],
        'scroll' => ['x' => 0, 'y' => 120],
        'selection' => array_merge([
            'selector' => '#title',
            'text' => 'UsePastel',
            'offset' => ['x' => 0.3926, 'y' => 0.5],
            'document' => ['x' => 561, 'y' => 301],
        ], $selection),
    ];
}

test('comment threads keep the element anchor alongside the viewport point', function () {
    [, , $canvas, $member] = createCommentableCanvas();

    $this->actingAs($member)
        ->post(route('canvases.review.comment-threads.store', $canvas->public_id), [
            'body' => 'Pinned to the title.',
            'anchor' => elementAnchorPayload(),
        ])
        ->assertSessionHasNoErrors();

    $anchor = CommentThread::query()->sole()->anchor;

    expect($anchor['strategy'])->toBe('element_offset')
        ->and($anchor['element'])->toEqual(['selector' => '#title', 'offset' => ['x' => 0.3926, 'y' => 0.5], 'text' => 'UsePastel'])
        ->and($anchor['document'])->toEqual(['x' => 561, 'y' => 301])
        ->and($anchor['normalized'])->toEqual(['x' => 0.4424, 'y' => 0.2038])
        ->and($anchor['route']['path'])->toBe('/blog/post')
        ->and($anchor['scroll'])->toEqual(['x' => 0, 'y' => 120]);

    $this->actingAs($member)
        ->get(route('canvases.review', $canvas->public_id))
        ->assertInertia(fn (Assert $page) => $page
            ->where('canvas.review.threads.0.anchor.element.selector', '#title')
            ->where('canvas.review.threads.0.anchor.document', ['x' => 561, 'y' => 301]));
});

test('threads without an element anchor fall back to coordinates and a derived document point', function () {
    [, , $canvas, $member] = createCommentableCanvas();

    $this->actingAs($member)->post(route('canvases.review.comment-threads.store', $canvas->public_id), [
        'body' => 'Coordinates only.',
        'anchor' => [
            'normalized' => ['x' => 0.5, 'y' => 0.25],
            'viewport' => ['width' => 1000, 'height' => 800],
            'scroll' => ['x' => 0, 'y' => 400],
        ],
    ])->assertSessionHasNoErrors();

    expect(CommentThread::query()->sole()->anchor['strategy'])->toBe('viewport_normalized');

    // Document point = viewport point + scroll (500, 200 + 400).
    $this->actingAs($member)
        ->get(route('canvases.review', $canvas->public_id))
        ->assertInertia(fn (Assert $page) => $page
            ->where('canvas.review.threads.0.anchor.element', null)
            ->where('canvas.review.threads.0.anchor.document', ['x' => 500, 'y' => 600]));
});

test('element anchors are bounded and validated', function (array $selection, string $errorKey) {
    [, , $canvas, $member] = createCommentableCanvas();

    $this->actingAs($member)
        ->post(route('canvases.review.comment-threads.store', $canvas->public_id), [
            'body' => 'Invalid anchor.',
            'anchor' => elementAnchorPayload($selection),
        ])
        ->assertSessionHasErrors($errorKey);

    expect(CommentThread::query()->count())->toBe(0);
})->with([
    'selector too long' => [['selector' => str_repeat('div > ', 300)], 'anchor.selection.selector'],
    'offset above 1' => [['offset' => ['x' => 1.5, 'y' => 0.5]], 'anchor.selection.offset.x'],
    'negative document point' => [['document' => ['x' => -1, 'y' => 0]], 'anchor.selection.document.x'],
    'text too long' => [['text' => str_repeat('a', 301)], 'anchor.selection.text'],
]);

test('threads carry permanent numbers, reply counts and the reviewer client context', function () {
    [, , $canvas, $member] = createCommentableCanvas();

    foreach (['First', 'Second'] as $body) {
        $this->actingAs($member)->post(route('canvases.review.comment-threads.store', $canvas->public_id), [
            'body' => $body,
            'anchor' => elementAnchorPayload() + ['client' => ['browser' => 'Edge 154', 'os' => 'Windows 10+', 'device' => 'desktop']],
        ])->assertSessionHasNoErrors();
    }
    $first = CommentThread::query()->orderBy('id')->firstOrFail();
    $this->actingAs($member)->post(route('review.comment-threads.comments.store', $first->public_id), ['body' => 'A reply']);

    // Numbers follow creation order (the first thread is #1) whatever the list sort order is.
    foreach (['latest', 'oldest'] as $sort) {
        $this->actingAs($member)
            ->get(route('canvases.review', ['canvas' => $canvas->public_id, 'thread_sort' => $sort]))
            ->assertInertia(fn (Assert $page) => $page->where('canvas.review.threads', function ($threads) use ($first): bool {
                $byId = collect($threads)->keyBy('id');

                return $byId[$first->public_id]['number'] === 1
                    && $byId[$first->public_id]['replyCount'] === 1
                    && collect($threads)->pluck('number')->sort()->values()->all() === [1, 2]
                    // MySQL JSON columns reorder keys, so compare without key order.
                    && $byId[$first->public_id]['anchor']['client'] == ['browser' => 'Edge 154', 'os' => 'Windows 10+', 'device' => 'desktop'];
            }));
    }
});

test('client context values are validated', function () {
    [, , $canvas, $member] = createCommentableCanvas();

    $this->actingAs($member)
        ->post(route('canvases.review.comment-threads.store', $canvas->public_id), [
            'body' => 'Bad device.',
            'anchor' => elementAnchorPayload() + ['client' => ['device' => 'smart-fridge']],
        ])
        ->assertSessionHasErrors('anchor.client.device');
});
