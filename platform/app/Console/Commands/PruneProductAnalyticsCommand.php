<?php

namespace App\Console\Commands;

use App\Domain\Analytics\Actions\PruneProductAnalyticsEvents;
use Illuminate\Console\Command;

class PruneProductAnalyticsCommand extends Command
{
    protected $signature = 'canvascue:analytics-prune';

    protected $description = 'Delete expired privacy-safe product analytics events';

    public function handle(PruneProductAnalyticsEvents $prune): int
    {
        $deleted = $prune->handle();
        $this->info("Pruned {$deleted} expired product analytics events.");

        return self::SUCCESS;
    }
}
