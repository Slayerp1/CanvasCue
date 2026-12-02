<?php

namespace App\Domain\Canvases\Actions;

use App\Domain\Activity\Actions\RecordActivity;
use App\Models\Canvas;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class MoveCanvas
{
    public function __construct(private readonly RecordActivity $recordActivity) {}

    public function handle(Canvas $canvas, ?Project $project, User $actor): void
    {
        if ($project !== null && $project->workspace_id !== $canvas->workspace_id) {
            throw new InvalidArgumentException('A canvas cannot move across workspaces.');
        }

        DB::transaction(function () use ($canvas, $project, $actor): void {
            $lockedCanvas = Canvas::query()->lockForUpdate()->findOrFail($canvas->getKey());

            if ($lockedCanvas->project_id === $project?->id) {
                return;
            }

            $previousProjectPublicId = $lockedCanvas->project?->public_id;
            $lockedCanvas->update(['project_id' => $project?->id]);

            $this->recordActivity->handle(
                $lockedCanvas->workspace_id,
                $actor,
                $lockedCanvas,
                'canvas.moved',
                [
                    'canvas_public_id' => $lockedCanvas->public_id,
                    'previous_project_public_id' => $previousProjectPublicId,
                    'project_public_id' => $project?->public_id,
                ],
            );
        });
    }
}
