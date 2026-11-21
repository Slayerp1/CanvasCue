<?php

use App\Domain\Canvases\Actions\InviteGuestToCanvas;
use App\Models\Canvas;
use App\Models\CanvasShareLink;
use App\Models\CommentThread;
use App\Models\GuestIdentity;
use App\Models\User;
use App\Models\WorkspaceMember;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

function linkSharedCanvas(): array
{
    [$workspace, , $canvas, , $owner] = createCommentableCanvas();
    $canvas->forceFill(['guest_access_mode' => Canvas::GUEST_ACCESS_LINK, 'guest_commenting_enabled' => true])->save();

    return [$canvas, $owner, $workspace];
}

function copyShortLink($test, User $user, Canvas $canvas): string
{
    $url = $test->actingAs($user)->postJson(route('canvases.share-links.current', $canvas->public_id))->assertOk()->json('url');
    expect($url)->toMatch('#/l/[0-9A-Za-z]{10}$#');

    return substr($url, strrpos($url, '/') + 1);
}

test('copy link returns a short link that is reused and stored only as a hash', function () {
    [$canvas, $owner] = linkSharedCanvas();

    $response = $this->actingAs($owner)->postJson(route('canvases.share-links.current', $canvas->public_id))
        ->assertOk()
        ->assertJsonPath('guestAccess', true);
    expect($response->headers->get('Cache-Control'))->toContain('no-store');
    $code = copyShortLink($this, $owner, $canvas);

    expect(substr($response->json('url'), -10))->toBe($code)
        ->and(CanvasShareLink::query()->count())->toBe(1);
    $link = CanvasShareLink::query()->sole();
    expect($link->short_code_hash)->toBe(hash('sha256', $code))
        ->and($link->short_code_hash)->not->toBe($code);
});

test('the short link opens the team review for members and the guest view for everyone else', function () {
    [$canvas, $owner] = linkSharedCanvas();
    $code = copyShortLink($this, $owner, $canvas);

    $this->get('/l/'.$code)->assertRedirect(route('canvases.review', $canvas->public_id));

    auth()->logout();
    $this->get('/l/'.$code)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('canvases/review')
            ->where('isGuest', true)
            ->where('guestToken', $code));
});

test('a team-only canvas short link asks guests to sign in and refuses other workspaces', function () {
    [, , $canvas, $member, $owner] = createCommentableCanvas(WorkspaceMember::ROLE_MEMBER);
    $canvas->forceFill(['guest_access_mode' => Canvas::GUEST_ACCESS_INVITED])->save();

    $this->actingAs($owner)->postJson(route('canvases.share-links.current', $canvas->public_id))
        ->assertOk()
        ->assertJsonPath('guestAccess', false);
    $code = copyShortLink($this, $owner, $canvas);

    $this->actingAs($member)->get('/l/'.$code)->assertRedirect(route('canvases.review', $canvas->public_id));
    $this->actingAs(createOutsider())->get('/l/'.$code)->assertForbidden();

    auth()->logout();
    $this->get('/l/'.$code)->assertRedirect(route('login'));
    $this->get('/guest/c/'.$code)->assertNotFound();
});

test('a revoked short link stops working and the next copy makes a new one', function () {
    [$canvas, $owner] = linkSharedCanvas();
    $first = copyShortLink($this, $owner, $canvas);
    CanvasShareLink::query()->sole()->forceFill(['revoked_at' => now()])->save();

    $second = copyShortLink($this, $owner, $canvas);

    expect($second)->not->toBe($first);
    auth()->logout();
    $this->get('/l/'.$first)->assertNotFound();
    $this->get('/l/'.$second)->assertOk();
});

test('malformed or unknown short codes are not found', function () {
    $this->get('/l/short')->assertNotFound();
    $this->get('/l/'.str_repeat('a', 11))->assertNotFound();
    $this->get('/l/AAAAAAAAAA')->assertNotFound();
});

test('another workspace cannot get a canvas share link', function () {
    [$canvas] = linkSharedCanvas();

    $this->actingAs(createOutsider())->postJson(route('canvases.share-links.current', $canvas->public_id))->assertForbidden();

    expect(CanvasShareLink::query()->count())->toBe(0);
});

test('an anonymous visit asks for a name and creates no guest reviewer', function () {
    [$canvas, $owner] = linkSharedCanvas();
    $code = copyShortLink($this, $owner, $canvas);
    auth()->logout();

    $this->get('/l/'.$code)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('canvas.review.guest.needsName', true)
            ->where('canvas.review.guest.name', null));

    expect(GuestIdentity::query()->count())->toBe(0);
});

test('a guest must give a name before commenting, and comments carry that name', function () {
    [$canvas, $owner] = linkSharedCanvas();
    $code = copyShortLink($this, $owner, $canvas);
    auth()->logout();

    $thread = [
        'body' => 'Logo is reversed.',
        'canvas_version_id' => $canvas->versions()->firstOrFail()->public_id,
        'anchor' => ['normalized' => ['x' => 0.4, 'y' => 0.6], 'viewport' => ['width' => 1440, 'height' => 900], 'route' => ['path' => '/'], 'scroll' => ['x' => 0, 'y' => 0]],
    ];
    $this->post('/guest/c/'.$code.'/threads', $thread)->assertForbidden();

    $this->post('/guest/c/'.$code.'/identify', ['name' => '  '])->assertSessionHasErrors('name');
    $this->post('/guest/c/'.$code.'/identify', ['name' => 'Srujan', 'email' => 'srujan@client.test'])->assertRedirect();
    $cookieName = 'canvascue_guest_'.$canvas->public_id;
    $cookie = Cookie::queued($cookieName);
    expect($cookie->getPath())->toBe('/');
    $this->withCookie($cookieName, $cookie->getValue());

    $this->get('/l/'.$code)->assertInertia(fn (Assert $page) => $page
        ->where('canvas.review.guest.needsName', false)
        ->where('canvas.review.guest.name', 'Srujan'));

    $this->post('/guest/c/'.$code.'/threads', $thread)->assertRedirect();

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
