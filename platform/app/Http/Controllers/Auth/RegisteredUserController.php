<?php

namespace App\Http\Controllers\Auth;

use App\Domain\Workspaces\Actions\CreatePersonalWorkspace;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\WorkspaceInvitation;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class RegisteredUserController extends Controller
{
    /**
     * Show the registration page.
     */
    public function create(Request $request): Response
    {
        return Inertia::render('auth/register', [
            'email' => $request->query('email', ''),
        ]);
    }

    /**
     * Handle an incoming registration request.
     *
     * @throws ValidationException
     */
    public function store(Request $request, CreatePersonalWorkspace $createPersonalWorkspace): RedirectResponse
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|lowercase|email|max:255|unique:'.User::class,
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
        ]);

        $createPersonalWorkspace->handle($user);

        // Process pending workspace invitation if it exists
        if ($pending = $request->session()->get('pending_workspace_invitation')) {
            $invitation = WorkspaceInvitation::where('public_id', $pending['id'])->first();

            if ($invitation &&
                $invitation->isPending() &&
                $invitation->email === $user->email &&
                hash('sha256', $pending['token']) === $invitation->token_hash
            ) {
                // Accept invitation and add to workspace
                $invitation->update(['accepted_at' => now()]);

                $invitation->workspace->members()->firstOrCreate(
                    ['user_id' => $user->id],
                    [
                        'role' => $invitation->role,
                        'joined_at' => now(),
                    ]
                );

                $invitation->workspace->activities()->create([
                    'user_id' => $user->id,
                    'action' => 'workspace_member_joined',
                    'description' => 'User joined the workspace via invitation after registration.',
                ]);

                // Set this as the active workspace, overriding the personal one just created
                $request->session()->put('active_workspace_id', $invitation->workspace_id);
            }

            $request->session()->forget('pending_workspace_invitation');
        }

        event(new Registered($user));

        Auth::login($user);

        return to_route('dashboard');
    }
}
