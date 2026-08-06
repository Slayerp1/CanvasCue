<?php

namespace App\Domain\Canvases\Actions;

use App\Domain\Activity\Actions\RecordActivity;
use App\Models\CanvasShareLink;
use App\Models\User;

class RevokeCanvasShareLink
{
    public function __construct(private readonly RecordActivity $recordActivity) {}

    public function handle(CanvasShareLink $link, User $actor): void
    {
        $link->update([
            'revoked_at' => now(),
        ]);

        $this->recordActivity->handle(
            $link->canvas->workspace_id,
            $actor,
            $link->canvas,
            'canvas.share_link_revoked',
            ['canvas_public_id' => $link->canvas->public_id]
        );
    }
}
