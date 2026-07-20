<?php

namespace App\Domain\Canvases\Actions;

use App\Models\Canvas;
use App\Models\CanvasShareLink;
use App\Models\User;
use Illuminate\Support\Str;

class GenerateCanvasShareLink
{
    /**
     * @return array{token: string, link: CanvasShareLink}
     */
    public function handle(Canvas $canvas, User $creator, ?\DateTimeInterface $expiresAt = null): array
    {
        $token = Str::random(32);

        $link = CanvasShareLink::create([
            'canvas_id' => $canvas->id,
            'token_hash' => hash('sha256', $token),
            'created_by_user_id' => $creator->id,
            'expires_at' => $expiresAt,
        ]);

        return [
            'token' => $token,
            'link' => $link,
        ];
    }
}
