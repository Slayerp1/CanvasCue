<?php

namespace App\Domain\Analytics\Actions;

use App\Models\ProductAnalyticsEvent;

class PruneProductAnalyticsEvents
{
    public function handle(): int
    {
        $deleted = 0;

        ProductAnalyticsEvent::query()
            ->where('expires_at', '<=', now())
            ->select('id')
            ->chunkById(500, function ($events) use (&$deleted): void {
                $ids = $events->pluck('id');
                $deleted += ProductAnalyticsEvent::query()->whereKey($ids)->delete();
            });

        return $deleted;
    }
}
