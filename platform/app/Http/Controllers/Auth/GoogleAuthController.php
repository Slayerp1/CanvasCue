<?php

namespace App\Http\Controllers\Auth;

use App\Domain\Auth\GoogleOAuth;
use App\Domain\Workspaces\Actions\AcceptPendingWorkspaceInvitation;
use App\Domain\Workspaces\Actions\CreatePersonalWorkspace;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/** "Continue with Google": sign in, link by verified email, or sign up. */
class GoogleAuthController extends Controller
{
    public function __construct(private readonly GoogleOAuth $google) {}

    public function redirect(Request $request): RedirectResponse
    {
        abort_unless($this->google->enabled(), 404);

        $flow = $this->google->begin();
        $request->session()->put('google_oauth', ['state' => $flow['state'], 'verifier' => $flow['verifier'], 'at' => now()->timestamp]);

        return redirect()->away($flow['url']);
    }

    public function callback(Request $request, CreatePersonalWorkspace $createPersonalWorkspace, AcceptPendingWorkspaceInvitation $acceptPendingInvitation): RedirectResponse
    {
        abort_unless($this->google->enabled(), 404);

        $flow = $request->session()->pull('google_oauth');
        $state = (string) $request->query('state', '');
        if (! is_array($flow) || $state === '' || ! hash_equals((string) $flow['state'], $state) || now()->timestamp - (int) $flow['at'] > 600) {
            return $this->fail('Your Google sign-in expired. Please try again.');
        }
        if ($request->filled('error') || ! is_string($request->query('code')) || $request->query('code') === '') {
            return $this->fail('Google sign-in was cancelled.');
        }

        try {
            $profile = $this->google->profile((string) $request->query('code'), (string) $flow['verifier']);
        } catch (Throwable $exception) {
            Log::warning('Google sign-in failed', ['reason' => $exception->getMessage()]);

            return $this->fail("We couldn't sign you in with Google. Please try again.");
        }

        if (! $profile['email_verified']) {
            return $this->fail('Your Google account email is not verified.');
        }
        if (! $this->google->allows($profile)) {
            return $this->fail('This Google account is not allowed to sign in here.');
        }

        $user = User::query()->where('google_sub', $profile['sub'])->first();
        $created = false;

        if ($user === null) {
            $user = User::query()->where('email', $profile['email'])->first();

            if ($user !== null) {
                if (! $user->google_sign_in_enabled) {
                    return $this->fail('Google sign-in is turned off for this account. Log in with your password.');
                }
                if ($user->google_sub !== null) {
                    // The email already belongs to a different Google account.
                    return $this->fail('This email is linked to a different Google account.');
                }
                // Google has verified the address, so link it. An account whose email was never verified may
                // have been registered by someone else (pre-hijack): reset its password and sign out its sessions.
                $updates = ['google_sub' => $profile['sub']];
                if ($user->email_verified_at === null) {
                    $updates += ['email_verified_at' => now(), 'password' => Hash::make(Str::random(64)), 'remember_token' => Str::random(60)];
                    DB::table('sessions')->where('user_id', $user->id)->delete();
                }
                $user->forceFill($updates)->save();
            } elseif ($this->google->registrationAllowed()) {
                $user = DB::transaction(function () use ($profile, $createPersonalWorkspace): User {
                    $user = User::create([
                        'name' => $profile['name'] ?: Str::before($profile['email'], '@'),
                        'email' => $profile['email'],
                        'password' => Hash::make(Str::random(64)),
                    ]);
                    $user->forceFill(['google_sub' => $profile['sub'], 'email_verified_at' => now()])->save();
                    $createPersonalWorkspace->handle($user);

                    return $user;
                });
                $created = true;
            } else {
                return $this->fail('No CanvasCue account uses this Google email. Ask your team for an invitation.');
            }
        } elseif (! $user->google_sign_in_enabled) {
            return $this->fail('Google sign-in is turned off for this account. Log in with your password.');
        }

        if ($created) {
            $acceptPendingInvitation->handle($request, $user);
            event(new Registered($user));
        }

        Auth::login($user, remember: true);
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard', absolute: false));
    }

    private function fail(string $message): RedirectResponse
    {
        return redirect()->route('login')->withErrors(['google' => $message]);
    }
}
