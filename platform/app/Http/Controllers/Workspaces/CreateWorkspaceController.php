<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CreateWorkspaceController extends Controller
{
    /**
     * Create a new workspace.
     */
    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $ownedWorkspacesCount = Workspace::where('owner_user_id', $user->id)->count();
        if ($ownedWorkspacesCount >= 5) {
            return redirect()->back()->withErrors([
                'name' => 'You cannot own more than 5 workspaces.',
            ]);
        }

        $validated = $request->validate([
            'name' => [
                'required', 
                'string', 
                'max:255',
                function ($attribute, $value, $fail) use ($request) {
                    $exists = Workspace::where('name', $value)
                        ->where('owner_user_id', $request->user()->id)
                        ->exists();
                    if ($exists) {
                        $fail('You already have a workspace with this name.');
                    }
                }
            ],
        ]);

        $user = $request->user();

        $workspace = DB::transaction(function () use ($validated, $user) {
            $baseSlug = Str::slug($validated['name']) ?: 'workspace';
            $slug = $baseSlug;
            $suffix = 2;

            while (Workspace::where('slug', $slug)->exists()) {
                $slug = "{$baseSlug}-{$suffix}";
                $suffix++;
            }

            $workspace = Workspace::create([
                'owner_user_id' => $user->id,
                'name' => $validated['name'],
                'slug' => $slug,
                'default_timezone' => $user->timezone ?? 'UTC',
                'settings' => [],
                'plan_code' => 'free',
            ]);

            $workspace->members()->create([
                'user_id' => $user->id,
                'role' => WorkspaceMember::ROLE_OWNER,
                'joined_at' => now(),
            ]);

            return $workspace;
        });

        $request->session()->put('active_workspace_id', $workspace->id);

        return redirect()->back()->with('success', 'Workspace created successfully.');
    }
}
