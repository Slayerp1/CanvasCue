<?php

namespace App\Console\Commands;

use App\Domain\Storage\PruneOrphanedStorage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class PruneStorageCommand extends Command
{
    protected $signature = 'canvascue:prune-storage
        {--dry-run : Report what would be removed without deleting anything}
        {--grace-hours=24 : Never touch anything newer than this (minimum 1)}';

    protected $description = 'Delete stored files that no canvas, version, image, comment or attachment uses any more';

    public function handle(PruneOrphanedStorage $prune): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $report = $prune->handle(max(1, (int) $this->option('grace-hours')), $dryRun);

        $verb = $dryRun ? 'Would remove' : 'Removed';
        $this->info(sprintf(
            '%s %d unused files, %d stray files and %d unpacked site folders (%s); %d duplicate thumbnail records cleared.',
            $verb,
            $report['orphanAssets'],
            $report['strayFiles'],
            $report['siteFolders'],
            $this->size($report['bytes']),
            $report['rowsOnly'],
        ));

        // Counts only: no paths, names or ids in logs.
        Log::info('storage.pruned', ['dry_run' => $dryRun, ...$report]);

        return self::SUCCESS;
    }

    /** Human-readable size without the intl extension. */
    private function size(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $value = (float) $bytes;
        $unit = 0;
        while ($value >= 1024 && $unit < count($units) - 1) {
            $value /= 1024;
            $unit++;
        }

        return ($unit === 0 ? (string) $bytes : number_format($value, 1)).' '.$units[$unit];
    }
}
