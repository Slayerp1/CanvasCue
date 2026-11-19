<?php

use App\Models\Canvas;
use App\Models\CanvasShareLink;
use App\Models\CommentThread;
use App\Models\User;
use App\Models\WorkspaceMember;
use Inertia\Testing\AssertableInertia as Assert;

test('threads list mentioned members for the sidebar mention filter, but never for guests', function () {
    [$workspace, , $canvas, $owner] = createCommentableCanvas();
    $mentioned = User::factory()->create(['name' => 'Priya Dev', 'email' => 'priya@canvascue.test']);
    $workspace->members()->create(['user_id' => $mentioned->id, 'role' => WorkspaceMember::ROLE_MEMBER, 'joined_at' => now()]);

    $this->actingAs($owner)->post(route('canvases.review.comment-threads.store', $canvas->public_id), [
        'body' => 'Can @priya check the spacing?',
        'anchor' => ['normalized' => ['x' => 0.5, 'y' => 0.5], 'viewport' => ['width' => 1200, 'height' => 800]],
    ])->assertSessionHasNoErrors();

    $this->actingAs($owner)
        ->get(route('canvases.review', $canvas->public_id))
        ->assertInertia(fn (Assert $page) => $page->where('canvas.review.threads.0.mentionedUserIds', [$mentioned->public_id]));

    $canvas->forceFill(['guest_access_mode' => Canvas::GUEST_ACCESS_LINK])->save();
    CanvasShareLink::query()->create(['canvas_id' => $canvas->id, 'token_hash' => hash('sha256', 'mention-guest'), 'created_by_user_id' => $owner->id]);
    auth()->logout();

    $this->get('/guest/c/mention-guest')
        ->assertInertia(fn (Assert $page) => $page->where('canvas.review.threads.0.mentionedUserIds', []))
        ->assertDontSee($mentioned->public_id);

    expect(CommentThread::query()->count())->toBe(1);
});
