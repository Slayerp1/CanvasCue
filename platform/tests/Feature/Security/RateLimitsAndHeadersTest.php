<?php

use App\Models\Canvas;
use App\Models\CanvasShareLink;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;

test('a canvas password cannot be brute-forced: the sixth attempt in a minute is refused', function () {
    [, , $canvas, , $owner] = createCommentableCanvas();
    $canvas->forceFill(['guest_access_mode' => Canvas::GUEST_ACCESS_LINK, 'password_hash' => Hash::make('correct-horse')])->save();
    CanvasShareLink::query()->create(['canvas_id' => $canvas->id, 'token_hash' => hash('sha256', 'pw-token'), 'created_by_user_id' => $owner->id]);

    foreach (range(1, 5) as $attempt) {
        $this->post('/guest/c/pw-token/unlock', ['password' => "wrong-{$attempt}"])->assertStatus(302);
    }

    $this->post('/guest/c/pw-token/unlock', ['password' => 'correct-horse'])->assertStatus(429);
});

test('guest identify, registration and search are rate limited', function () {
    foreach (range(1, 10) as $attempt) {
        $this->post('/guest/c/some-token/identify', ['name' => 'x']);
    }
    $this->post('/guest/c/some-token/identify', ['name' => 'x'])->assertStatus(429);

    foreach (range(1, 5) as $attempt) {
        $this->post('/register', ['name' => 'x', 'email' => "spam{$attempt}@example.test", 'password' => 'short', 'password_confirmation' => 'short']);
    }
    $this->post('/register', ['name' => 'x', 'email' => 'spam6@example.test', 'password' => 'short', 'password_confirmation' => 'short'])->assertStatus(429);
});

test('app pages cannot be framed by other sites and carry baseline headers', function () {
    $this->get('/login')
        ->assertOk()
        ->assertHeader('Content-Security-Policy', "frame-ancestors 'self'")
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()')
        ->assertHeaderMissing('Strict-Transport-Security');

    $this->get('https://localhost/login')->assertHeader('Strict-Transport-Security', 'max-age=31536000');
});

test('responses with their own policy keep it', function () {
    Http::fake(['example.com/a.svg' => Http::response('<svg/>', 200, ['Content-Type' => 'image/svg+xml'])]);
    $url = URL::temporarySignedRoute('proxy.resource', now()->addMinutes(10), ['url' => 'http://example.com/a.svg']);

    $response = $this->get($url)->assertOk();

    expect($response->headers->get('Content-Security-Policy'))->toContain('sandbox')
        ->and($response->headers->get('X-Frame-Options'))->toBeNull();
});
