<?php

namespace App\Domain\Operations\Actions;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Readiness checks for uptime monitoring: database, cache, storage and the job queue.
 *
 * Each check reports "ok", "degraded" or "down" with a short, fixed message and its duration. Messages
 * never include exception text (it can contain hosts, paths or credentials); failures are logged instead.
 */
class RunHealthChecks
{
    /**
     * @return array{status: string, checks: array<string, array{status: string, message: string, ms: int}>}
     */
    public function handle(): array
    {
        $checks = [
            'database' => $this->timed('database', fn (): array => $this->database()),
            'cache' => $this->timed('cache', fn (): array => $this->cache()),
            'storage' => $this->timed('storage', fn (): array => $this->storage()),
            'queue' => $this->timed('queue', fn (): array => $this->queue()),
        ];

        $statuses = array_column($checks, 'status');
        $status = in_array('down', $statuses, true) ? 'down' : (in_array('degraded', $statuses, true) ? 'degraded' : 'ok');

        return ['status' => $status, 'checks' => $checks];
    }

    /**
     * @param  callable(): array{0: string, 1: string}  $check
     * @return array{status: string, message: string, ms: int}
     */
    private function timed(string $name, callable $check): array
    {
        $started = hrtime(true);

        try {
            [$status, $message] = $check();
        } catch (Throwable $exception) {
            Log::warning('Health check failed', ['check' => $name, 'exception' => $exception::class]);
            [$status, $message] = ['down', 'Check failed.'];
        }

        return ['status' => $status, 'message' => $message, 'ms' => (int) round((hrtime(true) - $started) / 1_000_000)];
    }

    /** @return array{0: string, 1: string} */
    private function database(): array
    {
        DB::connection()->select('select 1');

        return ['ok', 'Database answered.'];
    }

    /** @return array{0: string, 1: string} */
    private function cache(): array
    {
        $key = 'health-check:'.Str::random(12);
        Cache::put($key, 'ok', 30);
        $value = Cache::get($key);
        Cache::forget($key);

        return $value === 'ok' ? ['ok', 'Cache stored and read a value.'] : ['down', 'Cache did not return the stored value.'];
    }

    /** @return array{0: string, 1: string} */
    private function storage(): array
    {
        $disk = Storage::disk();
        $path = 'health-checks/'.Str::random(16).'.txt';
        $disk->put($path, 'ok');
        $read = $disk->get($path);
        $disk->delete($path);

        return $read === 'ok' ? ['ok', 'Storage wrote, read and deleted a file.'] : ['down', 'Storage did not return the written file.'];
    }

    /** @return array{0: string, 1: string} */
    private function queue(): array
    {
        if (config('queue.default') !== 'database') {
            return ['ok', 'Queue backlog is not measured for this queue driver.'];
        }

        $backlogMinutes = max(1, (int) config('canvascue.health.queue_backlog_minutes', 10));
        $waiting = DB::table(config('queue.connections.database.table', 'jobs'))
            ->whereNull('reserved_at')
            ->where('available_at', '<=', now()->subMinutes($backlogMinutes)->getTimestamp())
            ->count();

        $failedWindow = max(1, (int) config('canvascue.health.failed_jobs_window_minutes', 60));
        $failed = DB::table(config('queue.failed.table', 'failed_jobs'))
            ->where('failed_at', '>=', now()->subMinutes($failedWindow))
            ->count();

        if ($waiting > 0) {
            return ['degraded', "{$waiting} job(s) waiting longer than {$backlogMinutes} minutes."];
        }
        if ($failed > 0) {
            return ['degraded', "{$failed} job(s) failed in the last {$failedWindow} minutes."];
        }

        return ['ok', 'No queue backlog and no recent failures.'];
    }
}
