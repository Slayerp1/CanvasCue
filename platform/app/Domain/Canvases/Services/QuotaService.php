<?php

namespace App\Domain\Canvases\Services;

use App\Models\UsageCounter;
use App\Models\Workspace;

class QuotaService
{
    public function reserveCanvas(Workspace $workspace): void
    {
        $counter = UsageCounter::query()->lockForUpdate()->firstOrCreate(
            ['workspace_id' => $workspace->id],
            ['canvas_limit' => (int) config('canvascue.quotas.canvas_limit', 25), 'canvas_count' => 0],
        );

        if ($counter->canvas_count >= $counter->canvas_limit) {
            throw new QuotaExceeded;
        }

        $counter->increment('canvas_count');
    }

    public function releaseCanvas(Workspace $workspace): void
    {
        UsageCounter::query()->where('workspace_id', $workspace->id)->lockForUpdate()->first()?->decrement('canvas_count');
    }

    public function usage(Workspace $workspace): array
    {
        $counter = UsageCounter::query()->firstOrCreate(
            ['workspace_id' => $workspace->id],
            ['canvas_limit' => (int) config('canvascue.quotas.canvas_limit', 25), 'canvas_count' => 0],
        );

        return ['used' => $counter->canvas_count, 'limit' => $counter->canvas_limit];
    }
}
