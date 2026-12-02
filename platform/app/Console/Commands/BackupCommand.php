<?php

namespace App\Console\Commands;

use App\Notifications\OperationsAlertNotification;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;

/**
 * Runs scripts/ops/backup.sh, copies the result to the off-site disk when one is configured, and deletes
 * backups older than the retention period (locally and off-site). A failure emails OPS_ALERT_EMAIL and
 * exits non-zero, so a pre-deploy backup stops the deploy before migrations.
 */
class BackupCommand extends Command
{
    protected $signature = 'canvascue:backup {--reason=scheduled : Why the backup runs, for the log (scheduled, pre-deploy, manual)}';

    protected $description = 'Back up the database and files, copy off-site, and apply retention';

    public function handle(): int
    {
        if (! config('canvascue.backups.enabled')) {
            $this->line('Backups are disabled (CANVASCUE_BACKUPS_ENABLED=false); nothing to do.');

            return self::SUCCESS;
        }

        $out = rtrim((string) config('canvascue.backups.path'), '/');
        if (str_starts_with($out.'/', storage_path('app').'/')) {
            return $this->reportFailure('the backup path is inside storage/app, which the backup itself archives');
        }
        File::ensureDirectoryExists($out, 0700);

        $script = dirname(base_path()).'/scripts/ops/backup.sh';
        $result = Process::timeout(3600)->run([$script, '--env-file', base_path('.env'), '--out', $out]);
        $folder = trim((string) collect(explode("\n", trim($result->output())))->last());
        if ($result->failed() || $folder === '' || ! is_dir($folder)) {
            return $this->reportFailure('backup.sh failed (exit '.$result->exitCode().')');
        }
        $this->info('Backup written ('.$this->option('reason').'): '.basename($folder));

        $disk = config('canvascue.backups.disk');
        if (is_string($disk) && $disk !== '') {
            foreach (File::files($folder) as $file) {
                $stream = fopen($file->getPathname(), 'r');
                $stored = Storage::disk($disk)->writeStream('backups/'.basename($folder).'/'.$file->getFilename(), $stream);
                is_resource($stream) && fclose($stream);
                if ($stored === false) {
                    return $this->reportFailure("copying {$file->getFilename()} to the off-site disk failed");
                }
            }
            $this->info("Copied off-site to disk '{$disk}'.");
        }

        $this->prune($out, $disk);

        return self::SUCCESS;
    }

    /** Delete backup folders older than the retention period, locally and off-site. */
    private function prune(string $out, mixed $disk): void
    {
        $days = max(1, (int) config('canvascue.backups.retention_days', 30));
        $cutoff = now()->subDays($days)->getTimestamp();
        $removed = 0;

        foreach (File::directories($out) as $directory) {
            if (filemtime($directory) < $cutoff) {
                File::deleteDirectory($directory);
                $removed++;
            }
        }

        if (is_string($disk) && $disk !== '') {
            foreach (Storage::disk($disk)->directories('backups') as $directory) {
                $files = Storage::disk($disk)->files($directory);
                $newest = collect($files)->map(fn (string $file) => Storage::disk($disk)->lastModified($file))->max();
                if ($newest !== null && $newest < $cutoff) {
                    Storage::disk($disk)->deleteDirectory($directory);
                    $removed++;
                }
            }
        }

        $this->line("Retention: kept {$days} days, removed {$removed} old backup(s).");
    }

    private function reportFailure(string $reason): int
    {
        $this->error("Backup failed: {$reason}.");
        $email = (string) config('canvascue.ops.alert_email', '');
        if ($email !== '') {
            Notification::route('mail', $email)->notify(new OperationsAlertNotification(
                subject: 'Backup failed',
                lines: ["The {$this->option('reason')} backup failed: {$reason}.", 'Check the server log and run `php artisan canvascue:backup` by hand.'],
            ));
        }

        return self::FAILURE;
    }
}
