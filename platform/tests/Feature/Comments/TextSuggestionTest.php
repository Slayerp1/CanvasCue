<?php

use App\Models\Canvas;
use App\Models\CanvasShareLink;
use App\Models\Comment;
use App\Models\CommentThread;
use Illuminate\Support\Facades\Cookie;

function suggestionAnchor(): array
{
    return [
        'normalized' => ['x' => 0.2, 'y' => 0.3],
        'viewport' => ['width' => 1280, 'height' => 800],
        'route' => ['path' => '/'],
        'selection' => ['selector' => 'main > h1', 'offset' => ['x' => 0.5, 'y' => 0.5], 'document' => ['x' => 100, 'y' => 200], 'text' => 'Building Tomorrow'],
    ];
}

test('a text suggestion is saved with the original and new text, with or without a note', function () {
    [, , $canvas, $member] = createCommentableCanvas();

    $this->actingAs($member)->post(route('canvases.review.comment-threads.store', $canvas->public_id), [
        'anchor' => suggestionAnchor(),
        'suggestion' => ['original' => 'Building Tomorrow', 'suggested' => 'Building Tomorrow, Together'],
    ])->assertSessionHasNoErrors();

    $comment = Comment::query()->sole();
    expect($comment->body)->toBe('Suggested a text change.')
        ->and($comment->metadata['suggestion'])->toEqual(['original' => 'Building Tomorrow', 'suggested' => 'Building Tomorrow, Together']);

    $this->actingAs($member)
        ->getJson(route('review.comment-threads.show', CommentThread::query()->sole()->public_id))
        ->assertJsonPath('thread.comments.0.suggestion.suggested', 'Building Tomorrow, Together');
});

test('unchanged or empty suggestions are rejected, and a plain comment still needs a body', function () {
    [, , $canvas, $member] = createCommentableCanvas();
    $url = route('canvases.review.comment-threads.store', $canvas->public_id);

    $this->actingAs($member)->post($url, ['anchor' => suggestionAnchor(), 'suggestion' => ['original' => 'Same', 'suggested' => 'Same']])
        ->assertSessionHasErrors('suggestion.suggested');
    $this->actingAs($member)->post($url, ['anchor' => suggestionAnchor(), 'suggestion' => ['original' => 'Old', 'suggested' => '']])
        ->assertSessionHasErrors('suggestion.suggested');
    $this->actingAs($member)->post($url, ['anchor' => suggestionAnchor()])->assertSessionHasErrors('body');

    expect(CommentThread::query()->count())->toBe(0);
});

test('guests can suggest text changes too', function () {
    [, , $canvas, , $owner] = createCommentableCanvas();
    $canvas->forceFill(['guest_access_mode' => Canvas::GUEST_ACCESS_LINK, 'guest_commenting_enabled' => true, 'status' => Canvas::STATUS_ACTIVE])->save();
    CanvasShareLink::query()->create(['canvas_id' => $canvas->id, 'token_hash' => hash('sha256', 'suggest-guest'), 'created_by_user_id' => $owner->id]);
    auth()->logout();

    $this->post('/guest/c/suggest-guest/identify', ['name' => 'Client']);
    $cookie = 'canvascue_guest_'.$canvas->public_id;
    $this->withCookie($cookie, Cookie::queued($cookie)->getValue())
        ->post('/guest/c/suggest-guest/threads', [
            'anchor' => suggestionAnchor(),
            'body' => 'Shorter please',
            'suggestion' => ['original' => 'Building Tomorrow', 'suggested' => 'Build Tomorrow'],
        ])->assertSessionHasNoErrors();

    $comment = Comment::query()->sole();
    expect($comment->body)->toBe('Shorter please')
        ->and($comment->metadata['suggestion']['suggested'])->toBe('Build Tomorrow');
});
