<?php

namespace App\Domain\Canvases\Actions;

use App\Models\Canvas;
use App\Models\CanvasVersion;

class CreateCanvasVersion
{
    public function execute(Canvas $canvas): CanvasVersion
    {
        $latestVersion = $canvas->versions()->max('version_number') ?? 0;

        return $canvas->versions()->create([
            'workspace_id' => $canvas->workspace_id,
            'project_id' => $canvas->project_id,
            'version_number' => $latestVersion + 1,
            'created_by_user_id' => auth()->id() ?? $canvas->created_by_user_id,
            'source_url' => $canvas->source_url,
            'normalized_url' => $canvas->normalized_url,
            'status' => Canvas::STATUS_ACTIVE,
        ]);
    }
}
