<?php

use App\Models\Canvas;
use App\Models\CanvasShareLink;
use App\Models\CanvasView;
use App\Models\WorkspaceMember;
use Illuminate\Support\Facades\Cookie;

test('opening the review page records the viewer once per five minutes', function () {
    [, , $canvas, $member] = createCommentableCanvas(WorkspaceMember::ROLE_MEMBER);

    $this->actingAs($member)->get(route('canvases.review', $canvas->public_id))->assertOk();
    $this->actingAs($member)->get(route('canvases.review', $canvas->public_id))->assertOk();
    expect(CanvasView::query()->sole()->view_count)->toBe(1);

    $this->travel(6)->minutes();
    $this->actingAs($member)->get(route('canvases.review', $canvas->public_id))->assertOk();
    expect(CanvasView::query()->sole()->view_count)->toBe(2);
});

test('managers see members and guests who viewed, newest first, with public ids only', function () {
    [, , $canvas, $member, $owner] = createCommentableCanvas(WorkspaceMember::ROLE_MEMBER);
    $canvas->forceFill(['guest_access_mode' => Canvas::GUEST_ACCESS_LINK])->save();
    CanvasShareLink::query()->create(['canvas_id' => $canvas->id, 'token_hash' => hash('sha256', 'view-guest'), 'created_by_user_id' => $owner->id]);

    $this->actingAs($member)->get(route('canvases.review', $canvas->public_id));
    auth()->logout();
    $this->travel(1)->minutes();
    $this->post('/guest/c/view-guest/identify', ['name' => 'Client Reviewer']);
    $cookie = 'canvascue_guest_'.$canvas->public_id;
    $this->withCookie($cookie, Cookie::queued($cookie)->getValue())->get('/guest/c/view-guest')->assertOk();

    $response = $this->actingAs($owner)->getJson(route('canvases.viewers', $canvas->public_id))->assertOk();
    expect($response->json('viewers.0.name'))->toBe('Client Reviewer')
        ->and($response->json('viewers.0.isGuest'))->toBeTrue()
        ->and($response->json('viewers.1.id'))->toBe($member->public_id)
        ->and($response->json('viewers.1.initials'))->not->toBe('');
});

test('only people who manage the canvas can list viewers', function () {
    [, , $canvas, $member] = createCommentableCanvas(WorkspaceMember::ROLE_MEMBER);
    $this->actingAs($member)->get(route('canvases.review', $canvas->public_id));

    $this->actingAs(createOutsider())->getJson(route('canvases.viewers', $canvas->public_id))->assertForbidden();
    auth()->logout();
    $this->getJson(route('canvases.viewers', $canvas->public_id))->assertUnauthorized();
});
