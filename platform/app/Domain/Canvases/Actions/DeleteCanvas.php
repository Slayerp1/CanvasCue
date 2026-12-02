<?php

namespace App\Domain\Canvases\Actions;

use App\Domain\Activity\Actions\RecordActivity;
use App\Domain\Canvases\Services\QuotaService;
use App\Models\Canvas;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class DeleteCanvas
{
    public function __construct(
        private readonly QuotaService $quotaService,
        private readonly RecordActivity $recordActivity
    ) {}

    /** Without an actor (console, queue, or a project's own delete hook outside a request) no activity is recorded. */
    public function handle(Canvas $canvas, ?User $actor = null): bool
    {
        return DB::transaction(function () use ($canvas, $actor) {
            $workspaceId = $canvas->workspace_id;
            $deleted = $canvas->delete();

            if ($deleted) {
                $this->quotaService->releaseCanvas($canvas->workspace);
            }

            if ($deleted && $actor !== null) {
                $this->recordActivity->handle(
                    $workspaceId,
                    $actor,
                    $canvas,
                    'canvas.deleted',
                    ['canvas_title' => $canvas->title ?: $canvas->source_url]
                );
            }

            return $deleted;
        });
    }
}
