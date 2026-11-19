<?php

namespace App\Broadcasting;

use App\Models\Canvas;
use App\Models\User;

class CanvasChannel
{
    /**
     * @return array{id: string, name: string}|false
     */
    public function join(User $user, string $publicId): array|false
    {
        $canvas = Canvas::query()
            ->with(['project.workspace', 'workspace'])
            ->where('public_id', $publicId)
            ->first();

        if ($canvas === null || $user->cannot('view', $canvas)) {
            return false;
        }

        return [
            'id' => $user->public_id,
            'name' => $user->name,
        ];
    }
}
