<?php

use App\Domain\Canvases\Actions\InviteGuestToCanvas;
use App\Models\Canvas;
use App\Models\CanvasShareLink;
use App\Models\CommentThread;
use App\Models\GuestIdentity;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

function linkSharedCanvas(): array
{
    [, , $canvas, , $owner] = createCommentableCanvas();
    $canvas->forceFill(['guest_access_mode' => Canvas::GUEST_ACCESS_LINK, 'guest_commenting_enabled' => true])->save();

    return [$canvas, $owner];
}

function tokenFromGuestUrl(string $url): string
{
    expect($url)->toContain('/guest/c/');

    return substr($url, strrpos($url, '/') + 1);
}

test('copy link returns a working guest link and reuses it on later copies', function () {
    [$canvas, $owner] = linkSharedCanvas();

    $first = $this->actingAs($owner)->postJson(route('canvases.share-links.current', $canvas->public_id))
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->json('url');
    $second = $this->postJson(route('canvases.share-links.current', $canvas->public_id))->assertOk()->json('url');

    expect($second)->toBe($first)
        ->and(CanvasShareLink::query()->count())->toBe(1);

    $token = tokenFromGuestUrl($first);
    $link = CanvasShareLink::query()->sole();
    expect($link->token_hash)->toBe(hash('sha256', $token))
        ->and($link->token_hash)->not->toBe($token);

    auth()->logout();
    $this->get('/guest/c/'.$token)->assertOk();
});

test('a revoked or expiring link is replaced by a new one', function () {
    [$canvas, $owner] = linkSharedCanvas();

    $first = $this->actingAs($owner)->postJson(route('canvases.share-links.current', $canvas->public_id))->json('url');
    CanvasShareLink::query()->sole()->forceFill(['revoked_at' => now()])->save();

    $second = $this->postJson(route('canvases.share-links.current', $canvas->public_id))->assertOk()->json('url');

    expect($second)->not->toBe($first)
        ->and(CanvasShareLink::query()->whereNull('revoked_at')->count())->toBe(1);
    auth()->logout();
    $this->get('/guest/c/'.tokenFromGuestUrl($first))->assertNotFound();
});

test('copy link refuses a guest link unless anyone with the link may open the canvas', function () {
    [, , $canvas, , $owner] = createCommentableCanvas();
    $canvas->forceFill(['guest_access_mode' => Canvas::GUEST_ACCESS_INVITED])->save();

    $this->actingAs($owner)->postJson(route('canvases.share-links.current', $canvas->public_id))
        ->assertStatus(422)
        ->assertJsonPath('code', 'share_link_unavailable');

    expect(CanvasShareLink::query()->count())->toBe(0);
});

test('another workspace cannot get a canvas guest link', function () {
    [$canvas] = linkSharedCanvas();

    $this->actingAs(createOutsider())->postJson(route('canvases.share-links.current', $canvas->public_id))->assertForbidden();

    expect(CanvasShareLink::query()->count())->toBe(0);
});

test('an anonymous visit asks for a name and creates no guest reviewer', function () {
    [$canvas, $owner] = linkSharedCanvas();
    $url = $this->actingAs($owner)->postJson(route('canvases.share-links.current', $canvas->public_id))->json('url');
    auth()->logout();

    $this->get('/guest/c/'.tokenFromGuestUrl($url))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('canvas.review.guest.needsName', true)
            ->where('canvas.review.guest.name', null));

    expect(GuestIdentity::query()->count())->toBe(0);
});

test('a guest must give a name before commenting, and comments carry that name', function () {
    [$canvas, $owner] = linkSharedCanvas();
    $token = tokenFromGuestUrl($this->actingAs($owner)->postJson(route('canvases.share-links.current', $canvas->public_id))->json('url'));
    auth()->logout();

    $thread = [
        'body' => 'Logo is reversed.',
        'canvas_version_id' => $canvas->versions()->firstOrFail()->public_id,
        'anchor' => ['normalized' => ['x' => 0.4, 'y' => 0.6], 'viewport' => ['width' => 1440, 'height' => 900], 'route' => ['path' => '/'], 'scroll' => ['x' => 0, 'y' => 0]],
    ];
    $this->post('/guest/c/'.$token.'/threads', $thread)->assertForbidden();

    $this->post('/guest/c/'.$token.'/identify', ['name' => '  '])->assertSessionHasErrors('name');
    $this->post('/guest/c/'.$token.'/identify', ['name' => 'Srujan', 'email' => 'srujan@client.test'])->assertRedirect();
    $cookieName = 'canvascue_guest_'.$canvas->public_id;
    $this->withCookie($cookieName, Cookie::queued($cookieName)->getValue());

    $this->get('/guest/c/'.$token)->assertInertia(fn (Assert $page) => $page
        ->where('canvas.review.guest.needsName', false)
        ->where('canvas.review.guest.name', 'Srujan'));

    $this->post('/guest/c/'.$token.'/threads', $thread)->assertRedirect();

    expect(CommentThread::query()->sole()->guestIdentity->display_name)->toBe('Srujan');
});

test('an invited guest is recorded on their visit but still asked for a name', function () {
    Notification::fake();
    [, , $canvas, , $owner] = createCommentableCanvas();
    $canvas->forceFill(['guest_access_mode' => Canvas::GUEST_ACCESS_INVITED, 'guest_commenting_enabled' => true])->save();
    $invitation = app(InviteGuestToCanvas::class)->handle($canvas, $owner, 'client@example.test', null, now()->addWeek());

    $this->get('/guest/c/'.$invitation['token'])
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('canvas.review.guest.needsName', true));

    expect(GuestIdentity::query()->sole()->email)->toBe('client@example.test');
});
