<?php

use App\Domain\Comments\Actions\CreateCommentThread;
use App\Models\CommentThread;

test('it creates an anchored comment thread with an initial comment', function () {
    [, , $canvas, $author] = createCommentableCanvas();

    $thread = app(CreateCommentThread::class)->handle(
        canvas: $canvas,
        author: $author,
        anchor: [
            'normalized' => ['x' => 0.23456, 'y' => 1.2],
            'viewport' => ['width' => 1439.6, 'height' => 899.4],
            'route' => ['path' => '/bridge-target', 'title' => 'Bridge Target Fixture'],
            'scroll' => ['x' => 0, 'y' => 321.8],
        ],
        body: 'Move this hero copy above the fold.',
        title: 'Hero copy placement',
    );

    expect($thread)->toBeInstanceOf(CommentThread::class)
        ->and($thread->workspace_id)->toBe($canvas->workspace_id)
        ->and($thread->project_id)->toBe($canvas->project_id)
        ->and($thread->canvas_id)->toBe($canvas->id)
        ->and($thread->created_by_user_id)->toBe($author->id)
        ->and($thread->status)->toBe(CommentThread::STATUS_OPEN)
        ->and($thread->anchor['schemaVersion'])->toBe(2)
        ->and($thread->anchor['strategy'])->toBe('viewport_normalized')
        ->and($thread->anchor['normalized']['x'])->toBe(0.2346)
        ->and($thread->anchor['normalized']['y'])->toBe(1)
        ->and($thread->anchor['viewport']['width'])->toBe(1440)
        ->and($thread->anchor['viewport']['height'])->toBe(899)
        ->and($thread->anchor['route']['path'])->toBe('/bridge-target')
        ->and($thread->anchor['scroll']['y'])->toBe(322)
        ->and($thread->comments)->toHaveCount(1)
        ->and($thread->comments->first()->workspace_id)->toBe($canvas->workspace_id)
        ->and($thread->comments->first()->author_user_id)->toBe($author->id)
        ->and($thread->comments->first()->body)->toBe('Move this hero copy above the fold.')
        ->and($thread->comments->first()->metadata['kind'])->toBe('thread_initial_comment');
});

test('it rejects empty bodies and incomplete anchors', function () {
    [, , $canvas, $author] = createCommentableCanvas();

    app(CreateCommentThread::class)->handle(
        canvas: $canvas,
        author: $author,
        anchor: [
            'normalized' => ['x' => 0.5, 'y' => 0.5],
            'viewport' => ['width' => 1440, 'height' => 900],
        ],
        body: '   ',
    );
})->throws(InvalidArgumentException::class, 'Comment body is required.');

test('it rejects anchors without normalized viewport coordinates', function () {
    [, , $canvas, $author] = createCommentableCanvas();

    app(CreateCommentThread::class)->handle(
        canvas: $canvas,
        author: $author,
        anchor: ['route' => ['path' => '/bridge-target']],
        body: 'Please check this.',
    );
})->throws(InvalidArgumentException::class, 'Anchor normalized coordinates and viewport are required.');
