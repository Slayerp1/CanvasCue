<?php

namespace App\Domain\Workspaces\Actions;

use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CreatePersonalWorkspace
{
    public function handle(User $user): Workspace
    {
        return DB::transaction(function () use ($user): Workspace {
            $workspace = Workspace::create([
                'owner_user_id' => $user->id,
                'name' => $this->workspaceName($user),
                'slug' => $this->uniqueSlug($user),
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
    }

    private function workspaceName(User $user): string
    {
        return "{$user->name}'s Workspace";
    }

    private function uniqueSlug(User $user): string
    {
        $base = Str::slug($user->name.' workspace') ?: 'workspace';
        $slug = $base;
        $suffix = 2;

        while (Workspace::query()->where('slug', $slug)->exists()) {
            $slug = "{$base}-{$suffix}";
            $suffix++;
        }

        return $slug;
    }
}
