<?php

namespace App\Http\Controllers\Settings;

use App\Domain\Auth\GoogleOAuth;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Show the user's profile settings page.
     */
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/profile', [
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            'status' => $request->session()->get('status'),
            'googleSignIn' => app(GoogleOAuth::class)->enabled() ? ['connected' => $request->user()->google_sub !== null] : null,
            'notificationPreferences' => array_merge([
                'email_notifications_enabled' => true,
                'email_notification_frequency' => 'every_30_minutes',
                'client_email_notifications_enabled' => true,
                'client_email_notification_frequency' => 'every_30_minutes',
            ], $request->user()->notification_preferences ?? []),
        ]);
    }

    /**
     * Update the user's profile settings.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $preferences = $request->user()->notification_preferences ?? [];

        foreach (['email_notifications_enabled', 'email_notification_frequency', 'client_email_notifications_enabled', 'client_email_notification_frequency'] as $key) {
            if (array_key_exists($key, $validated)) {
                $preferences[$key] = $validated[$key];
                unset($validated[$key]);
            }
        }

        $request->user()->fill($validated);
        $request->user()->notification_preferences = $preferences;

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        return to_route('profile.edit');
    }

    public function updateAvatar(Request $request): RedirectResponse
    {
        $request->validate(['avatar' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048']]);
        $user = $request->user();
        $oldAvatar = $user->avatar;
        $path = $request->file('avatar')->store('avatars', 'public');
        $user->update(['avatar' => '/storage/'.$path]);

        if ($oldAvatar) {
            $relativePath = parse_url($oldAvatar, PHP_URL_PATH);
            if ($relativePath && str_starts_with($relativePath, '/storage/')) {
                Storage::disk('public')->delete(str_replace('/storage/', '', $relativePath));
            }
        }

        return to_route('profile.edit');
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validate([
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
