<?php

namespace App\Broadcasting;

use App\Models\User;
use App\Models\Workspace;

class WorkspaceChannel
{
    /**
     * @return array{id: string, name: string}|false
     */
    public function join(User $user, string $publicId): array|false
    {
        $workspace = Workspace::query()
            ->where('public_id', $publicId)
            ->first();

        if ($workspace === null || $user->cannot('view', $workspace)) {
            return false;
        }

        return [
            'id' => $user->public_id,
            'name' => $user->name,
        ];
    }
}
