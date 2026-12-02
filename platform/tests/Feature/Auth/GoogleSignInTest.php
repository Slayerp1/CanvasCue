<?php

use App\Models\User;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config([
        'services.google.client_id' => 'test-client.apps.googleusercontent.com',
        'services.google.client_secret' => 'test-secret',
        'services.google.allowed_domains' => null,
        'services.google.allow_registration' => true,
    ]);
});

function fakeGoogle(array $profile = []): void
{
    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'ya29.test', 'token_type' => 'Bearer']),
        'https://openidconnect.googleapis.com/v1/userinfo' => Http::response(array_merge([
            'sub' => '1098765',
            'email' => 'Dana@Example.com',
            'email_verified' => true,
            'name' => 'Dana Reviewer',
        ], $profile)),
        '*' => Http::response('', 500),
    ]);
}

/** Starts the flow and returns the callback URL with a valid state. */
function googleCallbackUrl($test, string $code = 'auth-code'): string
{
    $location = $test->get(route('auth.google'))->assertRedirect()->headers->get('Location');
    parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

    return route('auth.google.callback', ['state' => $query['state'], 'code' => $code]);
}

test('the button and routes exist only when Google is configured', function () {
    config(['services.google.client_id' => null]);
    $this->get(route('login'))->assertInertia(fn ($page) => $page->where('googleSignIn', false));
    $this->get(route('auth.google'))->assertNotFound();

    config(['services.google.client_id' => 'test-client.apps.googleusercontent.com']);
    $this->get(route('login'))->assertInertia(fn ($page) => $page->where('googleSignIn', true));
    $this->get(route('register'))->assertInertia(fn ($page) => $page->where('googleSignIn', true));
});

test('redirects to Google with state and a PKCE S256 challenge that the token exchange proves', function () {
    fakeGoogle();
    $location = $this->get(route('auth.google'))->headers->get('Location');
    parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

    expect($location)->toStartWith('https://accounts.google.com/o/oauth2/v2/auth?')
        ->and($query['scope'])->toBe('openid email profile')
        ->and($query['code_challenge_method'])->toBe('S256')
        ->and($query['redirect_uri'])->toBe(url('/auth/google/callback'))
        ->and(strlen($query['state']))->toBe(40);

    $this->get(route('auth.google.callback', ['state' => $query['state'], 'code' => 'abc']))->assertRedirect(route('dashboard', absolute: false));

    Http::assertSent(function (ClientRequest $request) use ($query) {
        if ($request->url() !== 'https://oauth2.googleapis.com/token') {
            return false;
        }
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $request['code_verifier'], true)), '+/', '-_'), '=');

        return $challenge === $query['code_challenge'] && $request['code'] === 'abc' && $request['client_secret'] === 'test-secret';
    });
});

test('a new Google user is signed up with a verified email and a personal workspace', function () {
    fakeGoogle();

    $this->get(googleCallbackUrl($this))->assertRedirect(route('dashboard', absolute: false));

    $user = User::query()->where('email', 'dana@example.com')->sole();
    expect($user->google_sub)->toBe('1098765')
        ->and($user->name)->toBe('Dana Reviewer')
        ->and($user->email_verified_at)->not->toBeNull()
        ->and($user->workspaceMemberships()->count())->toBe(1);
    $this->assertAuthenticatedAs($user);
    expect($user->toArray())->not->toHaveKey('google_sub');
});

test('an existing verified account is linked by email and keeps its password', function () {
    $user = User::factory()->create(['email' => 'dana@example.com', 'password' => Hash::make('original-password')]);
    fakeGoogle();

    $this->get(googleCallbackUrl($this))->assertRedirect();

    $this->assertAuthenticatedAs($user);
    expect($user->fresh()->google_sub)->toBe('1098765')
        ->and(Hash::check('original-password', $user->fresh()->password))->toBeTrue();
});

test('linking an unverified account resets its password and ends its other sessions (pre-hijack)', function () {
    $user = User::factory()->unverified()->create(['email' => 'dana@example.com', 'password' => Hash::make('attacker-password')]);
    DB::table('sessions')->insert(['id' => 'attacker-session', 'user_id' => $user->id, 'payload' => '', 'last_activity' => now()->timestamp]);
    fakeGoogle();

    $this->get(googleCallbackUrl($this))->assertRedirect();

    $fresh = $user->fresh();
    expect(Hash::check('attacker-password', $fresh->password))->toBeFalse()
        ->and($fresh->email_verified_at)->not->toBeNull()
        ->and(DB::table('sessions')->where('id', 'attacker-session')->exists())->toBeFalse();
});

test('a returning user is found by Google id even after changing their email', function () {
    $user = User::factory()->create(['email' => 'old@example.com']);
    $user->forceFill(['google_sub' => '1098765'])->save();
    fakeGoogle(['email' => 'new@example.com']);

    $this->get(googleCallbackUrl($this))->assertRedirect();
    $this->assertAuthenticatedAs($user);
});

test('sign-in is refused for a forged state', function () {
    fakeGoogle();
    $this->get(route('auth.google.callback', ['state' => 'forged', 'code' => 'x']))
        ->assertRedirect(route('login'))->assertSessionHasErrors('google');
    $this->assertGuest();
});

test('an unverified Google email is refused, and a callback cannot be replayed', function () {
    fakeGoogle(['email_verified' => false]);
    $url = googleCallbackUrl($this);
    $this->get($url)->assertSessionHasErrors('google');
    $this->get($url)->assertSessionHasErrors('google'); // state is single-use
    $this->assertGuest();
    expect(User::query()->count())->toBe(0);
});

test('accounts that turned Google sign-in off, or that are linked to another Google account, are refused', function () {
    $off = User::factory()->create(['email' => 'dana@example.com', 'google_sign_in_enabled' => false]);
    fakeGoogle();
    $this->get(googleCallbackUrl($this))->assertSessionHasErrors('google');
    expect($off->fresh()->google_sub)->toBeNull();

    $off->forceFill(['google_sign_in_enabled' => true, 'google_sub' => 'someone-else'])->save();
    $this->get(googleCallbackUrl($this))->assertSessionHasErrors('google');
    $this->assertGuest();
});

test('only allowed Google domains may sign in', function () {
    config(['services.google.allowed_domains' => 'acme.com']);
    fakeGoogle();
    $this->get(googleCallbackUrl($this))->assertSessionHasErrors('google');
    $this->assertGuest();
});

test('with registration closed, unknown Google accounts are not signed up', function () {
    config(['services.google.allow_registration' => false]);
    fakeGoogle(['email' => 'dana@acme.com', 'hd' => 'acme.com']);
    $this->get(googleCallbackUrl($this))->assertSessionHasErrors('google');
    $this->assertGuest();
    expect(User::query()->count())->toBe(0);
});

test('a failed token exchange shows an error and signs nobody in', function () {
    Http::fake(['*' => Http::response(['error' => 'invalid_grant'], 400)]);
    $this->get(googleCallbackUrl($this))->assertSessionHasErrors('google');
    $this->assertGuest();
});
