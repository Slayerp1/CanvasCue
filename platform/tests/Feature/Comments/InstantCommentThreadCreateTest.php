<?php

use App\Events\CommentThreadCreated;
use App\Models\Canvas;
use App\Models\CanvasShareLink;
use App\Models\CommentThread;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Event;

/*
 * The review page saves a comment with one fetch() and swaps its optimistic pin for the returned
 * thread (docs/research/PASTEL_COMMENTING_PERFORMANCE_ANALYSIS.md, step 4).
 */

function instantAnchor(): array
{
    return [
        'normalized' => ['x' => 0.25, 'y' => 0.5],
        'viewport' => ['width' => 1200, 'height' => 800, 'mode' => 'desktop'],
        'route' => ['path' => '/pricing', 'title' => 'Pricing'],
        'scroll' => ['x' => 0, 'y' => 300],
        'selection' => [
            'selector' => '#plans > div:nth-of-type(2)',
            'text' => 'Pro plan',
            'offset' => ['x' => 0.5, 'y' => 0.25],
            'document' => ['x' => 300, 'y' => 700],
        ],
    ];
}

test('a JSON create returns the new thread instead of rebuilding the review page', function () {
    [, , $canvas, $member] = createCommentableCanvas();

    $response = $this->actingAs($member)
        ->postJson(route('canvases.review.comment-threads.store', $canvas->public_id), [
            'body' => 'Make the Pro plan stand out.',
            'anchor' => instantAnchor(),
        ])
        ->assertCreated()
        ->assertHeader('Cache-Control', 'no-store, private');

    $thread = CommentThread::query()->sole();

    $response->assertJsonPath('thread.id', $thread->public_id)
        ->assertJsonPath('thread.number', 1)
        ->assertJsonPath('thread.status', 'open')
        ->assertJsonPath('thread.anchor.element.selector', '#plans > div:nth-of-type(2)')
        ->assertJsonPath('thread.anchor.route.path', '/pricing')
        ->assertJsonPath('thread.firstComment.body', 'Make the Pro plan stand out.')
        ->assertJsonMissingPath('thread.workspace_id');
});

test('Inertia form posts still redirect back', function () {
    [, , $canvas, $member] = createCommentableCanvas();

    $this->actingAs($member)
        ->from(route('canvases.review', $canvas->public_id))
        ->withHeader('X-Inertia', 'true')
        ->post(route('canvases.review.comment-threads.store', $canvas->public_id), [
            'body' => 'Via Inertia.',
            'anchor' => instantAnchor(),
        ])
        ->assertRedirect(route('canvases.review', $canvas->public_id));
});

test('JSON create validation errors come back as 422 JSON and save nothing', function () {
    [, , $canvas, $member] = createCommentableCanvas();

    $this->actingAs($member)
        ->postJson(route('canvases.review.comment-threads.store', $canvas->public_id), [
            'body' => '',
            'anchor' => instantAnchor(),
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('body');

    expect(CommentThread::query()->count())->toBe(0);
});

test('a member of another workspace cannot create a thread through the JSON path', function () {
    [, , $canvas] = createCommentableCanvas();
    [, , , $outsider] = createCommentableCanvas();

    $this->actingAs($outsider)
        ->postJson(route('canvases.review.comment-threads.store', $canvas->public_id), [
            'body' => 'Cross-tenant.',
            'anchor' => instantAnchor(),
        ])
        ->assertForbidden();

    expect(CommentThread::query()->count())->toBe(0);
});

test('the creating tab is left out of the created broadcast when it sends its socket id', function () {
    Event::fake([CommentThreadCreated::class]);
    [, , $canvas, $member] = createCommentableCanvas();

    $this->actingAs($member)
        ->withHeader('X-Socket-ID', '1234.5678')
        ->postJson(route('canvases.review.comment-threads.store', $canvas->public_id), [
            'body' => 'Only others need the event.',
            'anchor' => instantAnchor(),
        ])
        ->assertCreated();

    Event::assertDispatched(CommentThreadCreated::class, fn (CommentThreadCreated $event): bool => $event->socket === '1234.5678'
        && $event->broadcastWith() === ['thread_id' => CommentThread::query()->sole()->public_id]);
});

test('without a socket id everyone, including the author, still receives the broadcast', function () {
    Event::fake([CommentThreadCreated::class]);
    [, , $canvas, $member] = createCommentableCanvas();

    $this->actingAs($member)
        ->postJson(route('canvases.review.comment-threads.store', $canvas->public_id), [
            'body' => 'Extension and other clients.',
            'anchor' => instantAnchor(),
        ])
        ->assertCreated();

    Event::assertDispatched(CommentThreadCreated::class, fn (CommentThreadCreated $event): bool => $event->socket === null);
});

test('guests get the guest-audience thread back from a JSON create', function () {
    [, , $canvas, , $owner] = createCommentableCanvas();
    $canvas->forceFill(['guest_access_mode' => Canvas::GUEST_ACCESS_LINK, 'guest_commenting_enabled' => true, 'status' => Canvas::STATUS_ACTIVE])->save();
    CanvasShareLink::query()->create(['canvas_id' => $canvas->id, 'token_hash' => hash('sha256', 'instant-guest'), 'created_by_user_id' => $owner->id]);

    $this->post('/guest/c/instant-guest/identify', ['name' => 'Client Reviewer'])->assertRedirect();
    $cookie = 'canvascue_guest_'.$canvas->public_id;
    $this->withCredentials()->withCookie($cookie, Cookie::queued($cookie)->getValue());

    $this->postJson('/guest/c/instant-guest/threads', [
        'body' => 'Guest feedback.',
        'anchor' => instantAnchor(),
    ])
        ->assertCreated()
        ->assertJsonPath('thread.creator.name', 'Client Reviewer')
        ->assertJsonPath('thread.visibility', CommentThread::VISIBILITY_PUBLIC)
        ->assertJsonPath('thread.labels', [])
        ->assertJsonPath('thread.assignee', null)
        ->assertJsonPath('thread.mentionedUserIds', []);
});
