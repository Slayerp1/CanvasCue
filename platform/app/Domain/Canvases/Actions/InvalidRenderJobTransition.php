<?php

namespace App\Domain\Canvases\Actions;

use App\Models\RenderJob;
use RuntimeException;

class InvalidRenderJobTransition extends RuntimeException
{
    public static function for(RenderJob $renderJob, string $targetStatus): self
    {
        return new self(sprintf(
            'Render job %s cannot transition from %s to %s.',
            $renderJob->public_id,
            $renderJob->status,
            $targetStatus,
        ));
    }
}
