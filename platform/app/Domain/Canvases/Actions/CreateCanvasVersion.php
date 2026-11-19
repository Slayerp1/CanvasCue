<?php

namespace App\Domain\Canvases\Actions;

use App\Domain\Activity\Actions\RecordActivity;
use App\Models\Canvas;
use App\Models\CanvasVersion;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CreateCanvasVersion
{
    public function __construct(private readonly RecordActivity $recordActivity) {}

    public function execute(Canvas $canvas, User $actor, bool $recordActivity = true): CanvasVersion
    {
        return DB::transaction(function () use ($canvas, $actor, $recordActivity): CanvasVersion {
            Canvas::query()->lockForUpdate()->findOrFail($canvas->getKey());
            $latestVersion = $canvas->versions()->max('version_number') ?? 0;

            $version = $canvas->versions()->create([
                'workspace_id' => $canvas->workspace_id,
                'project_id' => $canvas->project_id,
                'version_number' => $latestVersion + 1,
                'created_by_user_id' => $actor->id,
                'source_url' => $canvas->source_url,
                'normalized_url' => $canvas->normalized_url,
                'status' => Canvas::STATUS_ACTIVE,
            ]);

            if ($recordActivity) {
                $this->recordActivity->handle(
                    $canvas->workspace_id,
                    $actor,
                    $version,
                    'canvas.version_created',
                    [
                        'canvas_public_id' => $canvas->public_id,
                        'version_public_id' => $version->public_id,
                        'version_number' => $version->version_number,
                    ],
                );
            }

            return $version;
        });
    }
}
